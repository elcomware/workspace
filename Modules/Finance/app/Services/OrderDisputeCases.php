<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderDisputeCase;
use Modules\Finance\Models\OrderDisputeDecision;
use Modules\Finance\Models\OrderDisputeHold;
use Modules\Finance\Models\OrderInvoiceBinding;

/** Internal dispute review only. No refund amount, financial adjustment, provider or entitlement write. */
final class OrderDisputeCases
{
    private const array REASONS = ['source_discrepancy', 'possible_duplicate', 'contested_payment', 'other'];

    public function __construct(private readonly AccessControl $access, private readonly Approvals $approvals, private readonly AuditTrail $audit, private readonly AcceptedOrders $orders, private readonly LegalEntities $entities, private readonly OrderInvoiceEvidence $evidence, private readonly OrderBilling $billing) {}

    public function submit(Organization $org, Membership $actor, int $orderId, int $reviewerId, string $requestId, string $kind, string $reason, mixed $amount = null): OrderDisputeCase
    {
        if ($kind !== 'dispute' || $amount !== null || ! in_array($reason, self::REASONS, true) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $requestId) !== 1) {
            throw self::invalid();
        }

        return DB::transaction(function () use ($org, $actor, $orderId, $reviewerId, $requestId, $reason): OrderDisputeCase {
            $this->lockOrganization($org);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id), 'id'), true)) {
                throw self::invalid();
            }
            $reviewer = $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $this->access->lockGlobalPermission($org, $reviewer, 'access.manage');
            $existing = OrderDisputeCase::query()->where('organization_id', $org->id)->where('request_id', $requestId)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->order_id !== $orderId || $existing->reason_code !== $reason || $existing->requester_id !== $actor->id || $existing->requester_user_id !== $actor->user_id || $existing->reviewer_id !== $reviewer->id || $existing->reviewer_user_id !== $reviewer->user_id || ! hash_equals($existing->binding, self::binding($existing))) {
                    throw self::invalid();
                }

                if (! OrderDisputeHold::query()->where('organization_id', $org->id)->where('case_id', $existing->id)->exists()) {
                    throw self::invalid();
                }
                $prior = OrderDisputeDecision::query()->where('organization_id', $org->id)->where('case_id', $existing->id)->first();
                $this->assertApproval($existing, $prior === null ? 'pending' : ($prior->outcome === 'continue_hold' ? 'approved' : 'rejected'));

                return $existing;
            }
            [$order, $link] = $this->scope($org->id, $orderId) ?? throw self::invalid();
            $observed = $this->billing->lock($org->id, $orderId);
            if ($observed !== null && ($observed->organizationId !== $org->id || $observed->orderId !== $orderId || $observed->invoiceId !== $link->invoice_id || $observed->accountId !== $order->accountId || $observed->sellerId !== $order->sellerId || $observed->currency !== $order->currency || $observed->minorUnits !== $order->minorUnits || $observed->total !== $order->total || ! in_array($observed->state, ['collectible', 'settled'], true))) {
                throw self::invalid();
            }
            $case = new OrderDisputeCase([
                'organization_id' => $org->id, 'request_id' => $requestId, 'order_id' => $order->orderId, 'order_line_id' => $order->lineId,
                'invoice_id' => $link->invoice_id, 'account_id' => $order->accountId, 'seller_id' => $order->sellerId, 'currency' => $order->currency,
                'minor_units' => $order->minorUnits, 'order_total' => $order->total, 'source_binding' => $link->binding,
                'observed_billing_state' => $observed === null ? 'unavailable' : $observed->state, 'observed_verified_received' => $observed?->verifiedReceived,
                'reason_code' => $reason, 'requester_id' => $actor->id, 'requester_user_id' => $actor->user_id, 'reviewer_id' => $reviewer->id,
                'reviewer_user_id' => $reviewer->user_id, 'requested_at' => now(),
            ]);
            $binding = self::binding($case);
            $approvalId = $this->approvals->openConfiguration($org, $actor, $reviewer->id, new ConfigurationApproval($binding, $actor->user_id));
            $case->forceFill(['binding' => $binding, 'approval_id' => $approvalId]);
            $this->assertApproval($case, 'pending');
            $case->save();
            OrderDisputeHold::create(['organization_id' => $org->id, 'case_id' => $case->id, 'opened_at' => $case->requested_at]);
            $this->record($org, $actor, $case, 'submitted');

            return $case;
        });
    }

    public function review(Organization $org, Membership $actor, int $caseId): OrderDisputeCase
    {
        return DB::transaction(function () use ($org, $actor, $caseId): OrderDisputeCase {
            [$case, $reviewer] = $this->lockedReview($org, $actor, $caseId);
            $this->assertApproval($case, 'pending');
            $this->assertScope($case);
            $this->record($org, $reviewer, $case, 'opened');

            return $case;
        });
    }

    public function decide(Organization $org, Membership $actor, int $caseId, string $binding, string $outcome): OrderDisputeDecision
    {
        return DB::transaction(function () use ($org, $actor, $caseId, $binding, $outcome): OrderDisputeDecision {
            [$case, $reviewer] = $this->lockedReview($org, $actor, $caseId);
            if (! in_array($outcome, ['continue_hold', 'dismiss'], true) || ! hash_equals($case->binding, $binding)) {
                throw self::invalid();
            }
            $approvalState = $outcome === 'continue_hold' ? 'approved' : 'rejected';
            $prior = OrderDisputeDecision::query()->where('organization_id', $org->id)->where('case_id', $case->id)->first();
            if ($prior !== null) {
                if ($prior->outcome !== $outcome || $prior->reviewer_id !== $reviewer->id || $prior->reviewer_user_id !== $reviewer->user_id) {
                    throw self::invalid();
                }
                $this->assertApproval($case, $approvalState);

                return $prior;
            }
            $this->assertApproval($case, 'pending');
            $this->assertScope($case);
            if (! OrderDisputeHold::query()->where('organization_id', $org->id)->where('case_id', $case->id)->exists()) {
                throw self::invalid();
            }
            if ($this->approvals->decideConfiguration($org, $reviewer, $case->approval_id, $binding, $approvalState) !== $approvalState) {
                throw self::invalid();
            }
            $decision = OrderDisputeDecision::create(['organization_id' => $org->id, 'case_id' => $case->id, 'reviewer_id' => $reviewer->id, 'reviewer_user_id' => $reviewer->user_id, 'outcome' => $outcome, 'decided_at' => now()]);
            $this->record($org, $reviewer, $case, $outcome);

            return $decision;
        });
    }

    /** @return array{OrderDisputeCase,Membership} */
    private function lockedReview(Organization $org, Membership $actor, int $caseId): array
    {
        $this->lockOrganization($org);
        $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
        $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
        $case = OrderDisputeCase::query()->where('organization_id', $org->id)->whereKey($caseId)->lockForUpdate()->firstOrFail();
        abort_unless($case->reviewer_id === $actor->id && $case->reviewer_user_id === $actor->user_id && $case->requester_user_id !== $actor->user_id, 404);
        if (! hash_equals($case->binding, self::binding($case))) {
            throw self::invalid();
        }

        return [$case, $actor];
    }

    /** @return array{AcceptedOrderSnapshot,OrderInvoiceBinding}|null */
    private function scope(int $organizationId, int $orderId): ?array
    {
        $order = $this->orders->find($organizationId, $orderId);
        $link = OrderInvoiceBinding::query()->where('organization_id', $organizationId)->where('order_id', $orderId)->lockForUpdate()->first();
        if ($order === null || $order->organizationId !== $organizationId || $order->orderId !== $orderId || $link === null || $link->order_line_id !== $order->lineId) {
            return null;
        }
        $seller = $this->entities->lock($organizationId, $order->sellerId);
        $invoice = Invoice::query()->where('organization_id', $organizationId)->whereKey($link->invoice_id)->lockForUpdate()->first();
        if ($seller === null || $seller->status !== 'active' || $seller->currency !== $order->currency || $invoice === null) {
            return null;
        }
        if (! $this->evidence->matches($order, $invoice, $link->binding)) {
            return null;
        }

        return [$order, $link];
    }

    private function assertScope(OrderDisputeCase $case): void
    {
        [$order, $link] = $this->scope($case->organization_id, $case->order_id) ?? throw self::invalid();
        if ($order->lineId !== $case->order_line_id || $link->invoice_id !== $case->invoice_id || $order->accountId !== $case->account_id || $order->sellerId !== $case->seller_id || $order->currency !== $case->currency || $order->minorUnits !== $case->minor_units || $order->total !== $case->order_total || ! hash_equals($link->binding, $case->source_binding)) {
            throw self::invalid();
        }
    }

    private function assertApproval(OrderDisputeCase $case, string $expected): void
    {
        $state = $this->approvals->configurationState($case->organization_id, $case->approval_id, $case->binding);
        if ($state === null || $state['status'] !== $expected || $state['requesterId'] !== $case->requester_id || $state['reviewerId'] !== $case->reviewer_id || $state['authorUserId'] !== $case->requester_user_id) {
            throw self::invalid();
        }
    }

    private static function binding(OrderDisputeCase $case): string
    {
        return hash('sha256', json_encode(['order-dispute-review-v1', $case->organization_id, $case->request_id, $case->order_id, $case->order_line_id, $case->invoice_id, $case->account_id, $case->seller_id, $case->currency, $case->minor_units, $case->order_total, $case->source_binding, $case->observed_billing_state, $case->observed_verified_received, $case->reason_code, $case->requester_id, $case->requester_user_id, $case->reviewer_id, $case->reviewer_user_id, $case->requested_at->toDateTimeString()], JSON_THROW_ON_ERROR));
    }

    private function lockOrganization(Organization $org): void
    {
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
            throw self::invalid();
        }
    }

    private function record(Organization $org, Membership $actor, OrderDisputeCase $case, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.order_dispute.'.$event, 'order_dispute_case', $case->id, ['order_id' => $case->order_id, 'invoice_id' => $case->invoice_id]);
    }

    private static function invalid(): ValidationException
    {
        return ValidationException::withMessages(['dispute' => __('commerce-dispute.unavailable')]);
    }
}

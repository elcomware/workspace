<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderBillingSnapshot;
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
use Modules\Finance\Models\OrderDisputeReleaseDecision;
use Modules\Finance\Models\OrderDisputeReleaseRequest;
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

    public function requestRelease(Organization $org, Membership $actor, int $caseId, int $reviewerId, string $requestId, string $reason): OrderDisputeReleaseRequest
    {
        if (! in_array($reason, ['evidence_reconciled', 'dispute_resolved', 'duplicate_resolved'], true) || preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $requestId) !== 1) {
            throw self::invalid();
        }

        return DB::transaction(function () use ($org, $actor, $caseId, $reviewerId, $requestId, $reason): OrderDisputeReleaseRequest {
            $this->lockOrganization($org);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $case = OrderDisputeCase::query()->where('organization_id', $org->id)->whereKey($caseId)->lockForUpdate()->firstOrFail();
            $continued = $this->continued($case);
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || $reviewer->user_id === $case->requester_user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $case->requester_user_id), 'id'), true)) {
                throw self::invalid();
            }
            $reviewer = $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $this->access->lockGlobalPermission($org, $reviewer, 'access.manage');
            $existing = OrderDisputeReleaseRequest::query()->where('organization_id', $org->id)->where('request_id', $requestId)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->case_id !== $caseId || $existing->continued_decision_id !== $continued->id || $existing->requester_id !== $actor->id || $existing->requester_user_id !== $actor->user_id || $existing->reviewer_id !== $reviewer->id || $existing->reviewer_user_id !== $reviewer->user_id || $existing->reason_code !== $reason || ! hash_equals($existing->binding, self::releaseBinding($existing))) {
                    throw self::invalid();
                }
                $decision = $this->releaseDecision($existing);
                $this->assertReleaseApproval($case, $existing, $decision->outcome ?? 'pending');

                return $existing;
            }
            $this->assertUnreleased($case);
            if (OrderDisputeReleaseRequest::query()->where('organization_id', $org->id)->where('case_id', $caseId)->where('expires_at', '>', now())
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')->from('order_dispute_release_decisions as d')->whereColumn('d.organization_id', 'order_dispute_release_requests.organization_id')->whereColumn('d.release_request_id', 'order_dispute_release_requests.id');
                })->exists()) {
                throw self::invalid();
            }
            $billing = $this->releaseBilling($case);
            $requested = now();
            $release = new OrderDisputeReleaseRequest([
                'organization_id' => $org->id, 'request_id' => $requestId, 'case_id' => $caseId, 'continued_decision_id' => $continued->id,
                'case_binding' => $case->binding, 'observed_billing_state' => $billing->state, 'observed_verified_received' => $billing->verifiedReceived,
                'observed_remaining' => $billing->remaining, 'reason_code' => $reason, 'requester_id' => $actor->id, 'requester_user_id' => $actor->user_id,
                'reviewer_id' => $reviewer->id, 'reviewer_user_id' => $reviewer->user_id, 'requested_at' => $requested, 'expires_at' => $requested->copy()->addDays(7),
            ]);
            $binding = self::releaseBinding($release);
            $approvalId = $this->approvals->openConfiguration($org, $actor, $reviewer->id, new ConfigurationApproval($binding, $case->requester_user_id));
            $release->forceFill(['binding' => $binding, 'approval_id' => $approvalId]);
            $this->assertReleaseApproval($case, $release, 'pending');
            $release->save();
            $this->recordRelease($org, $actor, $release, 'submitted');

            return $release;
        });
    }

    public function reviewRelease(Organization $org, Membership $actor, int $releaseId): OrderDisputeReleaseRequest
    {
        return DB::transaction(function () use ($org, $actor, $releaseId): OrderDisputeReleaseRequest {
            [$case, $release, $reviewer] = $this->lockedRelease($org, $actor, $releaseId);
            $this->assertCurrentRelease($case, $release);
            $this->recordRelease($org, $reviewer, $release, 'opened');

            return $release;
        });
    }

    public function decideRelease(Organization $org, Membership $actor, int $releaseId, string $binding, string $outcome): OrderDisputeReleaseDecision
    {
        return DB::transaction(function () use ($org, $actor, $releaseId, $binding, $outcome): OrderDisputeReleaseDecision {
            [$case, $release, $reviewer] = $this->lockedRelease($org, $actor, $releaseId);
            if (! in_array($outcome, ['approved', 'rejected'], true) || ! hash_equals($release->binding, $binding)) {
                throw self::invalid();
            }
            $prior = $this->releaseDecision($release);
            if ($prior !== null) {
                if ($prior->outcome !== $outcome || $prior->reviewer_id !== $reviewer->id || $prior->reviewer_user_id !== $reviewer->user_id) {
                    throw self::invalid();
                }
                $this->assertReleaseApproval($case, $release, $outcome);

                return $prior;
            }
            $this->assertCurrentRelease($case, $release);
            if ($outcome === 'approved' && ! app(OrderRefundHoldRestrictions::class)->canRelease($org->id, $case->id)) {
                // A pending or approved refund review reserves the traced source and keeps this case held.
                throw self::invalid();
            }
            if ($this->approvals->decideConfiguration($org, $reviewer, $release->approval_id, $binding, $outcome) !== $outcome) {
                throw self::invalid();
            }
            $decision = OrderDisputeReleaseDecision::create([
                'organization_id' => $org->id, 'release_request_id' => $release->id, 'case_id' => $case->id, 'reviewer_id' => $reviewer->id, 'reviewer_user_id' => $reviewer->user_id,
                'outcome' => $outcome, 'decided_at' => now(),
            ]);
            $this->recordRelease($org, $reviewer, $release, $outcome);

            return $decision;
        });
    }

    /** Finance-internal transaction witness for an independently continued, still-active case. Caller authorizes its own action. */
    public function lockContinuedHold(Organization $org, int $caseId): OrderDisputeCase
    {
        if (DB::transactionLevel() === 0) {
            throw self::invalid();
        }
        $this->lockOrganization($org);
        $case = OrderDisputeCase::query()->where('organization_id', $org->id)->whereKey($caseId)->lockForUpdate()->firstOrFail();
        $this->continued($case);
        $this->assertUnreleased($case);
        $this->assertScope($case);

        return $case;
    }

    private function continued(OrderDisputeCase $case): OrderDisputeDecision
    {
        if (! hash_equals($case->binding, self::binding($case)) || ! OrderDisputeHold::query()->where('organization_id', $case->organization_id)->where('case_id', $case->id)->exists()) {
            throw self::invalid();
        }
        $decision = OrderDisputeDecision::query()->where('organization_id', $case->organization_id)->where('case_id', $case->id)->first();
        if ($decision === null || $decision->outcome !== 'continue_hold' || $decision->reviewer_id !== $case->reviewer_id || $decision->reviewer_user_id !== $case->reviewer_user_id) {
            throw self::invalid();
        }
        $this->assertApproval($case, 'approved');

        return $decision;
    }

    private function assertUnreleased(OrderDisputeCase $case): void
    {
        if (OrderDisputeReleaseDecision::query()->where('organization_id', $case->organization_id)->where('case_id', $case->id)->where('outcome', 'approved')->exists()) {
            throw self::invalid();
        }
    }

    private function releaseBilling(OrderDisputeCase $case): OrderBillingSnapshot
    {
        $this->assertScope($case);
        $observed = $this->billing->lock($case->organization_id, $case->order_id);
        if ($observed === null || $observed->organizationId !== $case->organization_id || $observed->orderId !== $case->order_id || $observed->invoiceId !== $case->invoice_id || $observed->accountId !== $case->account_id || $observed->sellerId !== $case->seller_id || $observed->currency !== $case->currency || $observed->minorUnits !== $case->minor_units || $observed->total !== $case->order_total || ! in_array($observed->state, ['collectible', 'settled'], true)) {
            throw self::invalid();
        }

        return $observed;
    }

    /** @return array{OrderDisputeCase,OrderDisputeReleaseRequest,Membership} */
    private function lockedRelease(Organization $org, Membership $actor, int $id): array
    {
        $this->lockOrganization($org);
        $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
        $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
        $release = OrderDisputeReleaseRequest::query()->where('organization_id', $org->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        $case = OrderDisputeCase::query()->where('organization_id', $org->id)->whereKey($release->case_id)->lockForUpdate()->firstOrFail();
        abort_unless($release->reviewer_id === $actor->id && $release->reviewer_user_id === $actor->user_id && $release->requester_user_id !== $actor->user_id && $case->requester_user_id !== $actor->user_id, 404);
        if (! hash_equals($release->binding, self::releaseBinding($release)) || ! hash_equals($case->binding, $release->case_binding) || $this->continued($case)->id !== $release->continued_decision_id) {
            throw self::invalid();
        }

        return [$case, $release, $actor];
    }

    private function assertCurrentRelease(OrderDisputeCase $case, OrderDisputeReleaseRequest $release): void
    {
        $this->assertUnreleased($case);
        $this->assertReleaseApproval($case, $release, 'pending');
        if ($release->expires_at->lte(now()) || $this->releaseDecision($release) !== null) {
            throw self::invalid();
        }
        $billing = $this->releaseBilling($case);
        if ($billing->state !== $release->observed_billing_state || $billing->verifiedReceived !== $release->observed_verified_received || $billing->remaining !== $release->observed_remaining) {
            throw self::invalid();
        }
    }

    private function releaseDecision(OrderDisputeReleaseRequest $release): ?OrderDisputeReleaseDecision
    {
        return OrderDisputeReleaseDecision::query()->where('organization_id', $release->organization_id)->where('release_request_id', $release->id)->where('case_id', $release->case_id)->first();
    }

    private function assertReleaseApproval(OrderDisputeCase $case, OrderDisputeReleaseRequest $release, string $expected): void
    {
        $state = $this->approvals->configurationState($release->organization_id, $release->approval_id, $release->binding);
        if ($state === null || $state['status'] !== $expected || $state['requesterId'] !== $release->requester_id || $state['reviewerId'] !== $release->reviewer_id || $state['authorUserId'] !== $case->requester_user_id) {
            throw self::invalid();
        }
    }

    private static function releaseBinding(OrderDisputeReleaseRequest $release): string
    {
        return hash('sha256', json_encode(['order-dispute-release-v1', $release->organization_id, $release->request_id, $release->case_id, $release->continued_decision_id, $release->case_binding, $release->observed_billing_state, $release->observed_verified_received, $release->observed_remaining, $release->reason_code, $release->requester_id, $release->requester_user_id, $release->reviewer_id, $release->reviewer_user_id, $release->requested_at->toDateTimeString(), $release->expires_at->toDateTimeString()], JSON_THROW_ON_ERROR));
    }

    private function recordRelease(Organization $org, Membership $actor, OrderDisputeReleaseRequest $release, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.order_dispute_release.'.$event, 'order_dispute_release_request', $release->id, ['case_id' => $release->case_id]);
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

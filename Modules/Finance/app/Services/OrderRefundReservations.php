<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderDisputeCase;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReservationDecision;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Manual refund review capacity only; no returned funds, negative payment, refund execution or ledger writes. */
final class OrderRefundReservations
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly OrderDisputeCases $cases,
        private readonly AcceptedOrders $orders,
        private readonly OrderReceivableEvidence $receivable,
        private readonly OrderReceiptAuthority $receipts,
        private readonly HostedCheckoutInFlight $checkout,
        private readonly OrderRefundReservationEvidence $evidence,
    ) {}

    /** @return array{caseId:int,receiptId:int,sourceAmount:string,unreservedAmount:string,currency:string,minorUnits:int} */
    public function quote(Organization $org, Membership $actor, int $caseId, int $receiptId): array
    {
        return DB::transaction(function () use ($org, $actor, $caseId, $receiptId): array {
            $this->lockOrganization($org);
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $this->requireEnabled();
            [$case, $source] = $this->source($org, $caseId, $receiptId);

            return ['caseId' => $case->id, 'receiptId' => $source->receiptId, 'sourceAmount' => $source->amount, 'unreservedAmount' => $this->remaining($case, $source), 'currency' => $case->currency, 'minorUnits' => $case->minor_units];
        });
    }

    /** @return list<array{receiptId:int,verifiedAt:string,amount:string,currency:string,minorUnits:int}> */
    public function sourceOptions(Organization $org, Membership $actor, int $caseId): array
    {
        return DB::transaction(function () use ($org, $actor, $caseId): array {
            $this->lockOrganization($org);
            $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $this->requireEnabled();
            [$case, $sources] = $this->sources($org, $caseId);

            return array_map(fn (VerifiedManualReceiptEvidence $source): array => ['receiptId' => $source->receiptId, 'verifiedAt' => $source->verifiedAt, 'amount' => $source->amount, 'currency' => $case->currency, 'minorUnits' => $case->minor_units], $sources);
        });
    }

    public function submit(Organization $org, Membership $actor, int $caseId, int $receiptId, string $amount, string $expectedUnreserved, int $reviewerId, string $requestId): OrderRefundReservation
    {
        $amount = SettlementAmount::positive($amount);
        $expected = SettlementAmount::positive($expectedUnreserved);
        if (! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $requestId)) {
            $this->invalid();
        }

        return DB::transaction(function () use ($org, $actor, $caseId, $receiptId, $amount, $expected, $reviewerId, $requestId): OrderRefundReservation {
            $this->lockOrganization($org);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $existing = OrderRefundReservation::query()->where('organization_id', $org->id)->where('request_id', $requestId)->lockForUpdate()->first();
            if ($existing !== null) {
                if ($existing->case_id !== $caseId || $existing->receipt_id !== $receiptId || $existing->amount !== $amount || $existing->quoted_unreserved !== $expected || $existing->requester_id !== $actor->id || $existing->requester_user_id !== $actor->user_id || $existing->reviewer_id !== $reviewerId || $this->evidence->state($existing, $this->decision($existing)) === null) {
                    $this->invalid();
                }

                return $existing;
            }
            $this->requireEnabled();
            [$case, $source] = $this->source($org, $caseId, $receiptId);
            $remaining = $this->remaining($case, $source);
            if (OrderRefundReservation::query()->where('organization_id', $org->id)->where('receipt_id', $source->receiptId)->count() >= 100
                || OrderRefundReservation::query()->where('organization_id', $org->id)->where('case_id', $case->id)->count() >= 100
                || $expected !== $remaining || bccomp($amount, $remaining, 4) > 0 || bccomp($amount, bcadd($amount, '0', $case->minor_units), 4) !== 0) {
                $this->invalid();
            }
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id), 'id'), true)) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $this->access->lockGlobalPermission($org, $reviewer, 'access.manage');
            $reservation = new OrderRefundReservation([
                'organization_id' => $org->id, 'request_id' => $requestId, 'case_id' => $case->id, 'order_id' => $case->order_id, 'order_line_id' => $case->order_line_id,
                'invoice_id' => $case->invoice_id, 'receipt_id' => $source->receiptId, 'account_id' => $case->account_id, 'seller_id' => $case->seller_id,
                'currency' => $case->currency, 'minor_units' => $case->minor_units, 'source_amount' => $source->amount, 'amount' => $amount, 'quoted_unreserved' => $remaining,
                'source_digest' => $source->digest, 'case_binding' => $case->binding, 'requester_id' => $actor->id, 'requester_user_id' => $actor->user_id,
                'reviewer_id' => $reviewer->id, 'reviewer_user_id' => $reviewer->user_id, 'requested_at' => now(),
            ]);
            $binding = OrderRefundReservationEvidence::binding($reservation);
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $reservation->forceFill(['approval_id' => $approval, 'binding' => $binding]);
            if ($this->evidence->state($reservation, null) !== 'pending') {
                $this->invalid();
            }
            $reservation->save();
            $this->record($org, $actor, $reservation, 'submitted');

            return $reservation;
        });
    }

    /** @return array{id:int,caseId:int,receiptId:int,amount:string,currency:string,binding:string,sourceStillMatches:bool} */
    public function review(Organization $org, Membership $actor, int $id): array
    {
        return DB::transaction(function () use ($org, $actor, $id): array {
            [$reservation, $actor] = $this->lockedReview($org, $actor, $id);
            if ($this->evidence->state($reservation, $this->decision($reservation)) !== 'pending') {
                $this->invalid();
            }
            $matches = $this->current($org, $reservation);
            $this->record($org, $actor, $reservation, 'opened');

            return ['id' => $reservation->id, 'caseId' => $reservation->case_id, 'receiptId' => $reservation->receipt_id, 'amount' => $reservation->amount, 'currency' => $reservation->currency, 'binding' => $reservation->binding, 'sourceStillMatches' => $matches];
        });
    }

    public function decide(Organization $org, Membership $actor, int $id, string $binding, string $outcome): OrderRefundReservationDecision
    {
        return DB::transaction(function () use ($org, $actor, $id, $binding, $outcome): OrderRefundReservationDecision {
            [$r, $actor] = $this->lockedReview($org, $actor, $id);
            if (! in_array($outcome, ['approved', 'declined'], true) || ! hash_equals($r->binding, $binding)) {
                $this->invalid();
            }
            $prior = $this->decision($r);
            $state = $this->evidence->state($r, $prior);
            if ($prior !== null) {
                if ($state !== $outcome) {
                    $this->invalid();
                }

                return $prior;
            }
            if ($state !== 'pending') {
                $this->invalid();
            }
            if ($outcome === 'approved') {
                $this->requireEnabled();
                if (! $this->current($org, $r)) {
                    $this->invalid();
                }
            }
            $approvalState = $outcome === 'approved' ? 'approved' : 'rejected';
            if ($this->approvals->decideConfiguration($org, $actor, $r->approval_id, $binding, $approvalState) !== $approvalState) {
                $this->invalid();
            }
            $decision = OrderRefundReservationDecision::create(['organization_id' => $org->id, 'reservation_id' => $r->id, 'reviewer_id' => $actor->id, 'reviewer_user_id' => $actor->user_id, 'outcome' => $outcome, 'decided_at' => now()]);
            $this->record($org, $actor, $r, $outcome);

            return $decision;
        });
    }

    /** Internal current approved reservation witness; caller authorizes and owns transaction.
     * @return array{OrderRefundReservation,VerifiedManualReceiptEvidence}
     */
    public function approvedSource(Organization $org, int $reservationId): array
    {
        if (DB::transactionLevel() === 0) {
            $this->invalid();
        }
        $this->lockOrganization($org);
        $reservation = OrderRefundReservation::query()->where('organization_id', $org->id)->whereKey($reservationId)->lockForUpdate()->firstOrFail();
        if ($this->evidence->state($reservation, $this->decision($reservation)) !== 'approved') {
            $this->invalid();
        }
        [$case, $source] = $this->source($org, $reservation->case_id, $reservation->receipt_id);
        if (! $this->matchesSource($case, $source, $reservation)) {
            $this->invalid();
        }
        $this->remaining($case, $source);

        return [$reservation, $source];
    }

    /** @return array{OrderDisputeCase,VerifiedManualReceiptEvidence} */
    private function source(Organization $org, int $caseId, int $receiptId): array
    {
        [$case, $sources] = $this->sources($org, $caseId);
        foreach ($sources as $candidate) {
            if ($candidate->receiptId === $receiptId) {
                return [$case, $candidate];
            }
        }
        $this->invalid();
    }

    /** @return array{OrderDisputeCase,list<VerifiedManualReceiptEvidence>} */
    private function sources(Organization $org, int $caseId): array
    {
        $case = $this->cases->lockContinuedHold($org, $caseId);
        $order = $this->orders->find($org->id, $case->order_id);
        $link = OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $case->order_id)->lockForUpdate()->first();
        $invoice = Invoice::query()->ofEntity($org->id, $case->seller_id)->whereKey($case->invoice_id)->lockForUpdate()->first();
        if ($order === null || $order->origin !== 'fixed_request' || $order->fulfilment !== 'service' || $link === null || $invoice === null || $link->invoice_id !== $invoice->id
            || $link->order_line_id !== $case->order_line_id || ! hash_equals($case->source_binding, $link->binding) || $this->checkout->blocksManualAllocation($org->id, $case->order_id)) {
            $this->invalid();
        }
        $entry = $this->receivable->verified($order, $invoice, $link);
        $evidence = $this->receipts->manualEvidence($invoice, $order->orderId);
        if ($entry === null || $evidence === null) {
            $this->invalid();
        }
        $debit = $entry->lines()->where('organization_id', $org->id)->where('debit', $order->total)->where('credit', '0')->first();
        $total = '0.0000';
        foreach ($evidence as $candidate) {
            if ($candidate->receivableAccountId !== $debit?->ledger_account_id || bccomp($candidate->amount, bcadd($candidate->amount, '0', $order->minorUnits), 4) !== 0) {
                $this->invalid();
            }
            $total = bcadd($total, $candidate->amount, 4);
        }
        if ($evidence === [] || ! is_numeric($order->total) || bccomp($total, $order->total, 4) > 0 || ($invoice->status === 'paid' && $total !== $order->total) || ($invoice->status === 'partially_paid' && bccomp($total, $order->total, 4) >= 0) || ! in_array($invoice->status, ['paid', 'partially_paid'], true)) {
            $this->invalid();
        }

        return [$case, $evidence];
    }

    /** Only review capacity. No completed adjustment authority is implemented. @return numeric-string */
    private function remaining(OrderDisputeCase $case, VerifiedManualReceiptEvidence $source): string
    {
        $reservations = OrderRefundReservation::query()->where('organization_id', $case->organization_id)->where('receipt_id', $source->receiptId)->limit(101)->get();
        if ($reservations->count() > 100) {
            $this->invalid();
        }
        $decisions = OrderRefundReservationDecision::query()->where('organization_id', $case->organization_id)->whereIn('reservation_id', $reservations->modelKeys())->get()->keyBy('reservation_id');
        $reserved = '0.0000';
        foreach ($reservations as $r) {
            $state = $this->evidence->state($r, $decisions->get($r->id));
            if ($state === null || $r->order_id !== $case->order_id || $r->order_line_id !== $case->order_line_id || $r->invoice_id !== $case->invoice_id || $r->account_id !== $case->account_id || $r->seller_id !== $case->seller_id || $r->currency !== $case->currency || $r->minor_units !== $case->minor_units || ! is_numeric($r->amount)) {
                $this->invalid();
            }
            if ($state !== 'declined') {
                if ($r->source_amount !== $source->amount || ! hash_equals($r->source_digest, $source->digest)) {
                    $this->invalid();
                }
                $reserved = bcadd($reserved, $r->amount, 4);
            }
        }
        if (bccomp($reserved, $source->amount, 4) > 0) {
            $this->invalid();
        }

        return bcsub($source->amount, $reserved, 4);
    }

    private function current(Organization $org, OrderRefundReservation $r): bool
    {
        try {
            [$case, $source] = $this->source($org, $r->case_id, $r->receipt_id);
            if (! $this->matchesSource($case, $source, $r)) {
                return false;
            }
            $this->remaining($case, $source);

            return true;
        } catch (ValidationException|HttpExceptionInterface) {
            return false;
        }
    }

    private function matchesSource(OrderDisputeCase $case, VerifiedManualReceiptEvidence $source, OrderRefundReservation $r): bool
    {
        return $case->order_id === $r->order_id && $case->order_line_id === $r->order_line_id && $case->invoice_id === $r->invoice_id && $case->account_id === $r->account_id && $case->seller_id === $r->seller_id
            && $case->currency === $r->currency && $case->minor_units === $r->minor_units && hash_equals($case->binding, $r->case_binding) && $source->amount === $r->source_amount && hash_equals($source->digest, $r->source_digest);
    }

    /** @return array{OrderRefundReservation,Membership} */
    private function lockedReview(Organization $org, Membership $actor, int $id): array
    {
        $this->lockOrganization($org);
        $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
        $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
        $r = OrderRefundReservation::query()->where('organization_id', $org->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless($r->reviewer_id === $actor->id && $r->reviewer_user_id === $actor->user_id && $r->requester_user_id !== $actor->user_id, 404);

        return [$r, $actor];
    }

    private function decision(OrderRefundReservation $r): ?OrderRefundReservationDecision
    {
        return OrderRefundReservationDecision::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->first();
    }

    private function lockOrganization(Organization $org): void
    {
        if (DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
            $this->invalid();
        }
    }

    private function requireEnabled(): void
    {
        if (config('finance-refund-review.enabled') !== true) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, OrderRefundReservation $r, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.manual_refund_review.'.$event, 'order_refund_reservation', $r->id, ['case_id' => $r->case_id, 'order_id' => $r->order_id, 'receipt_id' => $r->receipt_id]);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['refund' => __('Review the verified receipt and unreserved amount before reserving a refund review.')]);
    }
}

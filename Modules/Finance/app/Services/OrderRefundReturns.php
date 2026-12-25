<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\OrderRefundAdjustment;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReturnDecision;
use Modules\Finance\Models\OrderRefundReturnReview;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Separately corroborate an already recorded external bank return; never initiate funds or post a second journal. */
final class OrderRefundReturns
{
    public function __construct(private readonly AccessControl $access, private readonly Approvals $approvals, private readonly AuditTrail $audit, private readonly OrderRefundReservations $reservations, private readonly OrderRefundReturnEvidence $evidence) {}

    public function submit(Organization $org, Membership $actor, int $reservationId, int $bankId, int $transactionId, int $reviewerId, string $payee, string $evidence, string $requestId): OrderRefundReturnReview
    {
        $payee = trim($payee);
        $evidence = trim($evidence);
        if ($payee === '' || mb_strlen($payee) > 160 || $evidence === '' || mb_strlen($evidence) > 1000 || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $requestId) !== 1) {
            $this->invalid();
        }

        return DB::transaction(function () use ($org, $actor, $reservationId, $bankId, $transactionId, $reviewerId, $payee, $evidence, $requestId): OrderRefundReturnReview {
            $this->lockOrganization($org);
            $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
            $prior = OrderRefundReturnReview::query()->where('organization_id', $org->id)->where('request_id', $requestId)->lockForUpdate()->first();
            if ($prior !== null) {
                if ($prior->reservation_id !== $reservationId || $prior->bank_id !== $bankId || $prior->bank_transaction_id !== $transactionId || $prior->reviewer_id !== $reviewerId || $prior->requester_id !== $actor->id || $prior->requester_user_id !== $actor->user_id
                    || $prior->payee !== $payee || $prior->evidence !== $evidence || $this->evidence->state($prior, $this->decision($prior)) === null) {
                    $this->invalid();
                }

                return $prior;
            }
            $this->requireEnabled();
            [$reservation, $original] = $this->reservations->approvedSource($org, $reservationId);
            $source = $this->evidence->source($reservation, $original, $bankId, $transactionId, true);
            $reviewer = Membership::query()->where('organization_id', $org->id)->whereKey($reviewerId)->first();
            if ($source === null || $reviewer === null || $reviewer->user_id === $actor->user_id || $reviewer->id === $source->postedBy || $reviewer->id === $source->matchedBy
                || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($org->id, $actor->user_id, $actor->user_id), 'id'), true)
                || $this->conflicting($org->id, $reservationId, $transactionId) || OrderRefundReturnReview::query()->where('organization_id', $org->id)->where('reservation_id', $reservationId)->count() >= 100) {
                $this->invalid();
            }
            $this->access->lockGlobalPermission($org, $reviewer, 'finance.manage');
            $this->access->lockGlobalPermission($org, $reviewer, 'access.manage');
            $request = new OrderRefundReturnReview([
                'organization_id' => $org->id, 'request_id' => $requestId, 'reservation_id' => $reservationId,
                'bank_id' => $source->bankId, 'bank_transaction_id' => $source->transactionId, 'bank_match_id' => $source->matchId, 'journal_entry_id' => $source->entryId,
                'bank_line_id' => $source->bankLineId, 'receivable_line_id' => $source->receivableLineId, 'currency' => $reservation->currency, 'amount' => $reservation->amount,
                'reservation_binding' => $reservation->binding, 'source_binding' => $source->binding, 'payee' => $payee, 'evidence' => $evidence,
                'requester_id' => $actor->id, 'requester_user_id' => $actor->user_id, 'reviewer_id' => $reviewer->id, 'reviewer_user_id' => $reviewer->user_id, 'requested_at' => now(),
            ]);
            $binding = OrderRefundReturnEvidence::binding($request);
            $approval = $this->approvals->openConfiguration($org, $actor, $reviewer->id, new ConfigurationApproval($binding, $actor->user_id));
            $request->forceFill(['approval_id' => $approval, 'binding' => $binding]);
            if ($this->evidence->state($request, null) !== 'pending') {
                $this->invalid();
            }
            $request->save();
            $this->record($org, $actor, $request, 'submitted');

            return $request;
        });
    }

    /** Named reviewer only; encrypted payee/evidence are necessary to independently corroborate the return.
     * @return array{id:int,reservationId:int,amount:string,currency:string,payee:string,evidence:string,binding:string,sourceStillMatches:bool,sourceReference:?string,bookedOn:?string,receiptId:?int}
     */
    public function review(Organization $org, Membership $actor, int $id): array
    {
        return DB::transaction(function () use ($org, $actor, $id): array {
            [$request, $actor] = $this->lockedReview($org, $actor, $id);
            if ($this->evidence->state($request, $this->decision($request)) !== 'pending') {
                $this->invalid();
            }
            $current = $this->current($org, $request);
            $this->record($org, $actor, $request, 'opened');

            return ['id' => $request->id, 'reservationId' => $request->reservation_id, 'amount' => $request->amount, 'currency' => $request->currency, 'payee' => $request->payee, 'evidence' => $request->evidence, 'binding' => $request->binding, 'sourceStillMatches' => $current !== null, 'sourceReference' => $current === null ? null : $current[1]->reference, 'bookedOn' => $current === null ? null : $current[1]->bookedOn, 'receiptId' => $current === null ? null : $current[0]->receipt_id];
        });
    }

    public function decide(Organization $org, Membership $actor, int $id, string $binding, string $outcome): OrderRefundReturnDecision
    {
        return DB::transaction(function () use ($org, $actor, $id, $binding, $outcome): OrderRefundReturnDecision {
            [$request, $actor] = $this->lockedReview($org, $actor, $id);
            if (! in_array($outcome, ['approved', 'declined'], true) || ! hash_equals($request->binding, $binding)) {
                $this->invalid();
            }
            $prior = $this->decision($request);
            $state = $this->evidence->state($request, $prior);
            if ($prior !== null) {
                if ($state !== $outcome) {
                    $this->invalid();
                }
                if ($outcome === 'approved') {
                    $adjustment = OrderRefundAdjustment::query()->where('organization_id', $org->id)->where('review_id', $request->id)->first();
                    $current = $this->current($org, $request);
                    if ($adjustment === null || $current === null || ! hash_equals($adjustment->binding, OrderRefundAdjustmentEvidence::binding($adjustment, $request, $prior, $current[0]))) {
                        $this->invalid();
                    }
                }

                return $prior;
            }
            if ($state !== 'pending') {
                $this->invalid();
            }
            $current = null;
            if ($outcome === 'approved') {
                $this->requireEnabled();
                $current = $this->current($org, $request);
                if ($current === null || $this->conflicting($org->id, $request->reservation_id, $request->bank_transaction_id, $request->id)) {
                    $this->invalid();
                }
            }
            $approvalState = $outcome === 'approved' ? 'approved' : 'rejected';
            if ($this->approvals->decideConfiguration($org, $actor, $request->approval_id, $binding, $approvalState) !== $approvalState) {
                $this->invalid();
            }
            $decision = OrderRefundReturnDecision::create(['organization_id' => $org->id, 'review_id' => $request->id, 'reviewer_id' => $actor->id, 'reviewer_user_id' => $actor->user_id, 'outcome' => $outcome, 'decided_at' => now()]);
            if ($current !== null) {
                [$reservation, $source] = $current;
                $adjustment = new OrderRefundAdjustment(['organization_id' => $org->id, 'review_id' => $request->id, 'reservation_id' => $reservation->id, 'receipt_id' => $reservation->receipt_id,
                    'order_id' => $reservation->order_id, 'invoice_id' => $reservation->invoice_id, 'bank_transaction_id' => $source->transactionId, 'bank_match_id' => $source->matchId,
                    'journal_entry_id' => $source->entryId, 'currency' => $reservation->currency, 'amount' => $reservation->amount, 'verified_at' => now()]);
                $adjustment->binding = OrderRefundAdjustmentEvidence::binding($adjustment, $request, $decision, $reservation);
                $adjustment->save();
                $this->audit->record($org, $actor, 'finance.manual_refund_return.verified', 'order_refund_adjustment', $adjustment->id, ['reservation_id' => $reservation->id, 'receipt_id' => $reservation->receipt_id, 'journal_entry_id' => $source->entryId, 'amount' => $reservation->amount, 'currency' => $reservation->currency]);
            }
            $this->record($org, $actor, $request, $outcome);

            return $decision;
        });
    }

    private function conflicting(int $orgId, int $reservationId, int $transactionId, ?int $except = null): bool
    {
        if (OrderRefundAdjustment::query()->where('organization_id', $orgId)->where(fn ($q) => $q->where('reservation_id', $reservationId)->orWhere('bank_transaction_id', $transactionId))->exists()) {
            return true;
        }
        $reviews = OrderRefundReturnReview::query()->where('organization_id', $orgId)->where(fn ($q) => $q->where('reservation_id', $reservationId)->orWhere('bank_transaction_id', $transactionId))
            ->when($except !== null, fn ($q) => $q->where('id', '<>', $except))->limit(101)->get();
        if ($reviews->count() > 100) {
            return true;
        }
        $decisions = OrderRefundReturnDecision::query()->where('organization_id', $orgId)->whereIn('review_id', $reviews->modelKeys())->get()->keyBy('review_id');
        foreach ($reviews as $review) {
            if ($this->evidence->state($review, $decisions->get($review->id)) !== 'declined') {
                return true;
            }
        }

        return false;
    }

    /** @return array{OrderRefundReservation,ManualReturnBankEvidence}|null */
    private function current(Organization $org, OrderRefundReturnReview $request): ?array
    {
        try {
            [$reservation, $original] = $this->reservations->approvedSource($org, $request->reservation_id);
            $source = $this->evidence->source($reservation, $original, $request->bank_id, $request->bank_transaction_id, true);

            return $source !== null && $this->evidence->matches($request, $reservation, $source) ? [$reservation, $source] : null;
        } catch (ValidationException|HttpExceptionInterface) {
            return null;
        }
    }

    /** @return array{OrderRefundReturnReview,Membership} */
    private function lockedReview(Organization $org, Membership $actor, int $id): array
    {
        $this->lockOrganization($org);
        $actor = $this->access->lockGlobalPermission($org, $actor, 'finance.manage');
        $actor = $this->access->lockGlobalPermission($org, $actor, 'access.manage');
        $request = OrderRefundReturnReview::query()->where('organization_id', $org->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        abort_unless($request->reviewer_id === $actor->id && $request->reviewer_user_id === $actor->user_id && $request->requester_user_id !== $actor->user_id, 404);

        return [$request, $actor];
    }

    private function decision(OrderRefundReturnReview $request): ?OrderRefundReturnDecision
    {
        return OrderRefundReturnDecision::query()->where('organization_id', $request->organization_id)->where('review_id', $request->id)->first();
    }

    private function lockOrganization(Organization $org): void
    {
        if (DB::transactionLevel() === 0 || DB::getDriverName() !== 'pgsql' || Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
            $this->invalid();
        }
    }

    private function requireEnabled(): void
    {
        if (config('finance-refund-review.return_enabled') !== true) {
            $this->invalid();
        }
    }

    private function record(Organization $org, Membership $actor, OrderRefundReturnReview $request, string $event): void
    {
        $this->audit->record($org, $actor, 'finance.manual_refund_return.'.$event, 'order_refund_return_review', $request->id, ['reservation_id' => $request->reservation_id]);
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['refund' => __('Review the independently matched outgoing return and approved refund reservation.')]);
    }
}

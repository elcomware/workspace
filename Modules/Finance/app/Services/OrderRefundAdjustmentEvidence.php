<?php

namespace Modules\Finance\Services;

use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\OrderRefundAdjustment;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReservationDecision;
use Modules\Finance\Models\OrderRefundReturnDecision;
use Modules\Finance\Models\OrderRefundReturnReview;

/** Revalidate append-only return evidence source-by-source, never infer from review or invoice status. */
final class OrderRefundAdjustmentEvidence
{
    public function __construct(private readonly OrderRefundReservationEvidence $reservations, private readonly OrderRefundReturnEvidence $returns) {}

    public static function binding(OrderRefundAdjustment $a, OrderRefundReturnReview $review, OrderRefundReturnDecision $decision, OrderRefundReservation $reservation): string
    {
        return hash('sha256', json_encode(['verified_manual_return_adjustment_v1', $a->organization_id, $a->review_id, $a->reservation_id, $a->receipt_id, $a->order_id, $a->invoice_id,
            $a->bank_transaction_id, $a->bank_match_id, $a->journal_entry_id, $a->amount, $a->currency, $a->verified_at->copy()->utc()->format('Y-m-d\\TH:i:sP'), $review->binding,
            $review->approval_id, $decision->id, $decision->reviewer_id, $decision->decided_at->copy()->utc()->format('Y-m-d\\TH:i:sP'), $reservation->binding, $reservation->source_digest], JSON_THROW_ON_ERROR));
    }

    /** An actual adjustment or unresolved return review blocks automatic collection; do not trust a missing adjustment. */
    public function blocksCollectible(int $organizationId, int $orderId, int $invoiceId): bool
    {
        if (OrderRefundAdjustment::query()->where('organization_id', $organizationId)->where(fn ($q) => $q->where('order_id', $orderId)->orWhere('invoice_id', $invoiceId))->exists()) {
            return true;
        }
        $states = $this->reviewStates($organizationId, $orderId, $invoiceId);

        return $states === null || array_filter($states, fn (string $state): bool => $state !== 'declined') !== [];
    }

    /** Exact protected return review states, including reviews whose adjustment may be missing.
     * @return array<int,string>|null
     */
    private function reviewStates(int $organizationId, int $orderId, int $invoiceId): ?array
    {
        $reviews = OrderRefundReturnReview::query()->where('organization_id', $organizationId)->whereIn('reservation_id', OrderRefundReservation::query()->where('organization_id', $organizationId)
            ->where(fn ($q) => $q->where('order_id', $orderId)->orWhere('invoice_id', $invoiceId))->select('id'))->limit(101)->get();
        if ($reviews->count() > 100) {
            return null;
        }
        if ($reviews->isEmpty()) {
            return [];
        }
        $decisions = OrderRefundReturnDecision::query()->where('organization_id', $organizationId)->whereIn('review_id', $reviews->modelKeys())->get()->keyBy('review_id');
        $states = [];
        foreach ($reviews as $review) {
            $state = $this->returns->state($review, $decisions->get($review->id));
            if ($state === null) {
                return null;
            }
            $states[$review->id] = $state;
        }

        return $states;
    }

    /** @param list<VerifiedManualReceiptEvidence> $receipts
     * @return list<OrderRefundAdjustment>|null
     */
    public function forInvoice(Invoice $invoice, int $orderId, array $receipts): ?array
    {
        $rows = OrderRefundAdjustment::query()->where('organization_id', $invoice->organization_id)->where(fn ($q) => $q->where('order_id', $orderId)->orWhere('invoice_id', $invoice->id))->limit(101)->get();
        $states = $this->reviewStates($invoice->organization_id, $orderId, $invoice->id);
        if ($rows->count() > 100 || $states === null) {
            return null;
        }
        $approved = array_keys(array_filter($states, fn (string $state): bool => $state === 'approved'));
        $adjusted = $rows->pluck('review_id')->all();
        sort($approved);
        sort($adjusted);
        if ($approved !== $adjusted) {
            return null;
        }
        if ($rows->isEmpty()) {
            return [];
        }
        $originals = collect($receipts)->keyBy('receiptId');
        $requests = OrderRefundReturnReview::query()->where('organization_id', $invoice->organization_id)->whereIn('id', $rows->pluck('review_id'))->get()->keyBy('id');
        $decisions = OrderRefundReturnDecision::query()->where('organization_id', $invoice->organization_id)->whereIn('review_id', $rows->pluck('review_id'))->get()->keyBy('review_id');
        $reservations = OrderRefundReservation::query()->where('organization_id', $invoice->organization_id)->whereIn('id', $rows->pluck('reservation_id'))->get()->keyBy('id');
        $reservationDecisions = OrderRefundReservationDecision::query()->where('organization_id', $invoice->organization_id)->whereIn('reservation_id', $rows->pluck('reservation_id'))->get()->keyBy('reservation_id');
        $totals = [];
        foreach ($rows as $a) {
            $request = $requests->get($a->review_id);
            $decision = $decisions->get($a->review_id);
            $reservation = $reservations->get($a->reservation_id);
            $original = $originals->get($a->receipt_id);
            if ($request === null || $decision === null || $reservation === null || $original === null || $a->invoice_id !== $invoice->id || $a->order_id !== $orderId || $a->currency !== $invoice->currency
                || $reservation->order_id !== $orderId || $reservation->invoice_id !== $invoice->id || $reservation->account_id !== $invoice->account_id || $reservation->seller_id !== $invoice->legal_entity_id
                || $reservation->receipt_id !== $a->receipt_id || $reservation->amount !== $a->amount || $request->reservation_id !== $reservation->id || $request->bank_transaction_id !== $a->bank_transaction_id
                || $request->bank_match_id !== $a->bank_match_id || $request->journal_entry_id !== $a->journal_entry_id || $a->verified_at->isBefore($decision->decided_at) || $a->verified_at->isFuture()
                || $this->reservations->state($reservation, $reservationDecisions->get($reservation->id)) !== 'approved' || $this->returns->state($request, $decision) !== 'approved'
                || ! hash_equals($a->binding, self::binding($a, $request, $decision, $reservation)) || ! is_numeric($a->amount)) {
                return null;
            }
            $source = $this->returns->source($reservation, $original, $request->bank_id, $request->bank_transaction_id, true);
            if ($source === null || ! $this->returns->matches($request, $reservation, $source)) {
                return null;
            }
            $totals[$original->receiptId] = bcadd($totals[$original->receiptId] ?? '0', $a->amount, 4);
            if (bccomp($totals[$original->receiptId], $original->amount, 4) > 0) {
                return null;
            }
        }

        return array_values($rows->all());
    }
}

<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceiptReview;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;

/** Exact protected manual-payer association; a matched amount alone is not enough. */
final class OrderReceiptAuthority
{
    public function __construct(private readonly Approvals $approvals, private readonly HostedCheckoutInFlight $checkout) {}

    public static function reviewBinding(OrderReceiptReview $review): string
    {
        return hash('sha256', json_encode([
            $review->organization_id, $review->id, $review->order_id, $review->invoice_id, $review->account_id, $review->bank_id,
            $review->bank_transaction_id, $review->bank_match_id, $review->journal_entry_id, $review->amount, $review->currency,
            $review->source_binding, $review->requester_id, $review->reviewer_id, $review->getRawOriginal('payer'), $review->getRawOriginal('evidence'),
        ], JSON_THROW_ON_ERROR));
    }

    /** Stable source evidence includes the statement reference, not a guess from its amount. */
    public static function sourceBinding(OrderInvoiceBinding $link, BankAccount $bank, BankTransaction $transaction, BankTransactionMatch $match, JournalEntry $entry): string
    {
        return hash('sha256', json_encode([
            $link->binding, $bank->id, $bank->legal_entity_id, $bank->currency, $bank->ledger_account_id,
            $transaction->id, $transaction->bank_id, $transaction->booked_on->toDateString(), $transaction->reference, $transaction->amount,
            $match->id, $match->journal_line_id, $entry->id, $entry->currency, $entry->transaction_date->toDateString(),
        ], JSON_THROW_ON_ERROR));
    }

    public function bound(Invoice $invoice): bool
    {
        return OrderInvoiceBinding::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)->exists();
    }

    /** Caller holds organization lock before payment/invoice links; historical verification is unchanged. */
    public function blocksNewManualAllocation(Invoice $invoice): bool
    {
        $link = OrderInvoiceBinding::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)->first();

        return $link !== null && $this->checkout->blocksManualAllocation($invoice->organization_id, $link->order_id);
    }

    public function allows(Invoice $invoice, ?int $reviewId, int $bankId, int $transactionId, string $amount): bool
    {
        if (! $this->bound($invoice)) {
            return $reviewId === null;
        }
        if ($reviewId === null) {
            return false;
        }
        $review = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->whereKey($reviewId)->first();
        if ($review === null || $review->invoice_id !== $invoice->id || $review->bank_id !== $bankId
            || $review->bank_transaction_id !== $transactionId || $review->amount !== $amount) {
            return false;
        }

        return $this->approved($review, $invoice);
    }

    public function allowsAllocation(Invoice $invoice, Payment $payment, ?int $reviewId, string $amount): bool
    {
        if (! $this->bound($invoice)) {
            return $reviewId === null;
        }
        if ($reviewId === null) {
            return false;
        }
        $review = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->whereKey($reviewId)->first();

        return $review !== null && ! $this->blocksNewManualAllocation($invoice) && $review->invoice_id === $invoice->id && $review->journal_entry_id === $payment->entry_id
            && $review->amount === $amount && $payment->amount === $amount && $payment->account_id === $invoice->account_id
            && $payment->legal_entity_id === $invoice->legal_entity_id && $payment->currency === $invoice->currency
            && ! VerifiedReceipt::query()->where('organization_id', $invoice->organization_id)->where('bank_transaction_id', $review->bank_transaction_id)->exists()
            && $this->approved($review, $invoice);
    }

    private function approvedReview(OrderReceiptReview $review, Invoice $invoice): bool
    {
        if ($review->status !== 'approved' || $review->approval_id === null || $review->binding === null
            || $review->invoice_id !== $invoice->id || $review->account_id !== $invoice->account_id || $review->currency !== $invoice->currency
            || ! hash_equals($review->binding, self::reviewBinding($review))) {
            return false;
        }
        $state = $this->approvals->configurationState($review->organization_id, $review->approval_id, $review->binding);

        return $state !== null && $state['status'] === 'approved' && $state['decidedAt'] !== null
            && $state['requesterId'] === $review->requester_id && $state['reviewerId'] === $review->reviewer_id;
    }

    public function approved(OrderReceiptReview $review, Invoice $invoice): bool
    {
        return $this->approvedReview($review, $invoice) && $this->currentSource($review, $invoice);
    }

    public function currentSource(OrderReceiptReview $review, Invoice $invoice): bool
    {
        $current = $this->sourceBindings($invoice, [$review->id])[$review->id] ?? null;

        return $current !== null && hash_equals($review->source_binding, $current);
    }

    /** Batch source identity and reversal revalidation for a single order invoice.
     * @param  list<int>  $reviewIds
     * @return array<int,string>
     */
    private function sourceBindings(Invoice $invoice, array $reviewIds): array
    {
        if ($reviewIds === []) {
            return [];
        }
        $rows = DB::table('order_receipt_reviews as r')
            ->join('order_invoice_bindings as binding', fn ($j) => $j->on('binding.organization_id', '=', 'r.organization_id')->on('binding.order_id', '=', 'r.order_id')->on('binding.invoice_id', '=', 'r.invoice_id'))
            ->join('bank_accounts as b', fn ($j) => $j->on('b.organization_id', '=', 'r.organization_id')->on('b.id', '=', 'r.bank_id'))
            ->join('bank_transactions as t', fn ($j) => $j->on('t.organization_id', '=', 'r.organization_id')->on('t.id', '=', 'r.bank_transaction_id')->on('t.bank_id', '=', 'b.id')->on('t.entry_id', '=', 'r.journal_entry_id')->on('t.amount', '=', 'r.amount'))
            ->join('bank_transaction_matches as m', fn ($j) => $j->on('m.organization_id', '=', 'r.organization_id')->on('m.id', '=', 'r.bank_match_id')->on('m.bank_transaction_id', '=', 't.id'))
            ->join('journal_entries as e', fn ($j) => $j->on('e.organization_id', '=', 'r.organization_id')->on('e.id', '=', 'r.journal_entry_id'))
            ->where('r.organization_id', $invoice->organization_id)->where('r.invoice_id', $invoice->id)->whereIntegerInRaw('r.id', $reviewIds)
            ->where('b.legal_entity_id', $invoice->legal_entity_id)->where('e.legal_entity_id', $invoice->legal_entity_id)
            ->where('e.status', 'posted')->whereNull('e.reversal_of_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('journal_entries as reversal')->whereColumn('reversal.organization_id', 'e.organization_id')->whereColumn('reversal.legal_entity_id', 'e.legal_entity_id')->whereColumn('reversal.reversal_of_id', 'e.id')->where('reversal.status', 'posted'))
            ->get(['r.id as review_id', 'binding.binding as link', 'b.id as bank_id', 'b.legal_entity_id', 'b.currency as bank_currency', 'b.ledger_account_id',
                't.id as transaction_id', 't.bank_id as transaction_bank_id', 't.booked_on', 't.reference', 't.amount',
                'm.id as match_id', 'm.journal_line_id', 'e.id as entry_id', 'e.currency as entry_currency', 'e.transaction_date']);
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->review_id] = hash('sha256', json_encode([
                $row->link, (int) $row->bank_id, (int) $row->legal_entity_id, $row->bank_currency, (int) $row->ledger_account_id,
                (int) $row->transaction_id, (int) $row->transaction_bank_id, $row->booked_on, $row->reference, (string) $row->amount,
                (int) $row->match_id, (int) $row->journal_line_id, (int) $row->entry_id, $row->entry_currency, $row->transaction_date,
            ], JSON_THROW_ON_ERROR));
        }

        return $result;
    }

    /** @return numeric-string|null */
    public function received(Invoice $invoice, int $orderId, ?int $allowedPending = null): ?string
    {
        $pending = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)->where('status', 'pending')
            ->when($allowedPending !== null, fn ($q) => $q->where('id', '<>', $allowedPending))->exists();
        if ($pending) {
            return null;
        }
        $allocations = $invoice->allocations()->where('organization_id', $invoice->organization_id)->with('payment')->limit(101)->get();
        $verified = VerifiedReceipt::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)
            ->limit(101)->get()->keyBy('payment_id');
        $reviews = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)
            ->where('invoice_id', $invoice->id)->where('status', 'approved')->limit(101)->get()->keyBy('bank_transaction_id');
        if ($allocations->count() > 100 || $allocations->count() !== $verified->count() || $verified->count() !== $reviews->count()) {
            return null;
        }
        $currentSources = $this->sourceBindings($invoice, array_values($reviews->map(fn (OrderReceiptReview $review): int => $review->id)->all()));
        $received = '0.0000';
        foreach ($allocations as $allocation) {
            $payment = $allocation->payment;
            $receipt = $verified->get($allocation->payment_id);
            $review = $receipt === null ? null : $reviews->get($receipt->bank_transaction_id);
            if ($payment === null || $receipt === null || $review === null || $receipt->source_kind !== 'bank_statement'
                || $receipt->bank_match_id !== $review->bank_match_id || $receipt->journal_entry_id !== $review->journal_entry_id
                || $payment->organization_id !== $invoice->organization_id || $payment->entry_id !== $receipt->journal_entry_id
                || $payment->account_id !== $invoice->account_id || $payment->legal_entity_id !== $invoice->legal_entity_id
                || $payment->currency !== $invoice->currency || $payment->method !== 'bank'
                || $payment->amount !== $review->amount || ! is_numeric($allocation->amount) || $allocation->amount !== $review->amount
                || ! $this->approvedReview($review, $invoice)
                || ! isset($currentSources[$review->id]) || ! hash_equals($review->source_binding, $currentSources[$review->id])) {
                return null;
            }
            $received = bcadd($received, $allocation->amount, 4);
        }

        return $received;
    }
}

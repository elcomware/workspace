<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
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
    public function __construct(private readonly Approvals $approvals) {}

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

        return $review !== null && $review->invoice_id === $invoice->id && $review->journal_entry_id === $payment->entry_id
            && $review->amount === $amount && $payment->amount === $amount && $payment->account_id === $invoice->account_id
            && $payment->legal_entity_id === $invoice->legal_entity_id && $payment->currency === $invoice->currency
            && $this->approved($review, $invoice);
    }

    public function approved(OrderReceiptReview $review, Invoice $invoice): bool
    {
        if ($review->status !== 'approved' || $review->approval_id === null || $review->binding === null
            || $review->invoice_id !== $invoice->id || $review->account_id !== $invoice->account_id || $review->currency !== $invoice->currency
            || ! hash_equals($review->binding, self::reviewBinding($review))) {
            return false;
        }
        $state = $this->approvals->configurationState($review->organization_id, $review->approval_id, $review->binding);
        if ($state === null || $state['status'] !== 'approved' || $state['decidedAt'] === null
            || $state['requesterId'] !== $review->requester_id || $state['reviewerId'] !== $review->reviewer_id) {
            return false;
        }

        return $this->currentSource($review, $invoice);
    }

    public function currentSource(OrderReceiptReview $review, Invoice $invoice): bool
    {
        $link = OrderInvoiceBinding::query()->where('organization_id', $review->organization_id)->where('order_id', $review->order_id)->where('invoice_id', $invoice->id)->first();
        $bank = BankAccount::query()->ofEntity($review->organization_id, $invoice->legal_entity_id)->whereKey($review->bank_id)->first();
        $transaction = BankTransaction::query()->where('organization_id', $review->organization_id)->whereKey($review->bank_transaction_id)->first();
        $match = BankTransactionMatch::query()->where('organization_id', $review->organization_id)->whereKey($review->bank_match_id)->first();
        $entry = JournalEntry::query()->ofEntity($review->organization_id, $invoice->legal_entity_id)->whereKey($review->journal_entry_id)->first();
        if ($link === null || $bank === null || $transaction === null || $match === null || $entry === null
            || $transaction->bank_id !== $bank->id || $transaction->entry_id !== $entry->id || $match->bank_transaction_id !== $transaction->id
            || $review->amount !== $transaction->amount || $entry->status !== 'posted' || $entry->reversal_of_id !== null
            || JournalEntry::query()->ofEntity($review->organization_id, $invoice->legal_entity_id)->where('reversal_of_id', $entry->id)->where('status', 'posted')->exists()) {
            return false;
        }

        return hash_equals($review->source_binding, self::sourceBinding($link, $bank, $transaction, $match, $entry));
    }

    /** @return numeric-string|null */
    public function received(Invoice $invoice, int $orderId, ?int $allowedPending = null): ?string
    {
        $pending = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)->where('status', 'pending')
            ->when($allowedPending !== null, fn ($q) => $q->where('id', '<>', $allowedPending))->exists();
        if ($pending) {
            return null;
        }
        $allocations = $invoice->allocations()->where('organization_id', $invoice->organization_id)->with('payment')->get();
        $verified = VerifiedReceipt::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)
            ->get()->keyBy('payment_id');
        $reviews = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)
            ->where('invoice_id', $invoice->id)->where('status', 'approved')->get()->keyBy('bank_transaction_id');
        if ($allocations->count() !== $verified->count() || $verified->count() !== $reviews->count()) {
            return null;
        }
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
                || ! $this->approved($review, $invoice)) {
                return null;
            }
            $received = bcadd($received, $allocation->amount, 4);
        }

        return $received;
    }
}

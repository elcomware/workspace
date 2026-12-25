<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\OrderInvoiceBinding;
use Modules\Finance\Models\OrderReceiptReview;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;

/** Exact protected manual-payer association; a matched amount alone is not enough. */
final class OrderReceiptAuthority
{
    public function __construct(private readonly Approvals $approvals, private readonly HostedCheckoutInFlight $checkout, private readonly ProviderCaptureSettlementEvidence $provider, private readonly OrderRefundAdjustmentEvidence $refunds) {}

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

        return $link !== null && ($this->refunds->blocksCollectible($invoice->organization_id, $link->order_id, $invoice->id) || $this->checkout->blocksManualAllocation($invoice->organization_id, $link->order_id));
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
        if ($review->status !== 'approved' || $review->approval_id === null || $review->binding === null || $review->decided_at === null || $review->decided_at->isBefore($review->requested_at) || $review->decided_at->isFuture()
            || $review->invoice_id !== $invoice->id || $review->account_id !== $invoice->account_id || $review->currency !== $invoice->currency
            || ! hash_equals($review->binding, self::reviewBinding($review))) {
            return false;
        }
        $state = $this->approvals->configurationState($review->organization_id, $review->approval_id, $review->binding);

        $decisionAt = $state === null || $state['decidedAt'] === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $state['decidedAt']);

        return $state !== null && $state['status'] === 'approved' && $decisionAt !== false
            && $decisionAt->getTimestamp() <= $review->decided_at->getTimestamp()
            && $state['requesterId'] === $review->requester_id && $state['reviewerId'] === $review->reviewer_id;
    }

    public function approved(OrderReceiptReview $review, Invoice $invoice): bool
    {
        return $this->approvedReview($review, $invoice) && $this->currentSource($review, $invoice);
    }

    public function currentSource(OrderReceiptReview $review, Invoice $invoice): bool
    {
        $current = $this->sources($invoice, [$review->id])[$review->id] ?? null;

        return $current !== null && hash_equals($review->source_binding, $current->binding);
    }

    /** Batch source identity and reversal revalidation for a single order invoice.
     * @param  list<int>  $reviewIds
     * @return array<int,ManualReceiptSource>
     */
    private function sources(Invoice $invoice, array $reviewIds): array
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
            ->where('b.currency', $invoice->currency)->where('e.currency', $invoice->currency)
            ->whereColumn('e.transaction_date', 't.booked_on')->where('t.booked_on', '>=', $invoice->issued_on->toDateString())
            ->where('e.status', 'posted')->whereNull('e.reversal_of_id')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('journal_entries as reversal')->whereColumn('reversal.organization_id', 'e.organization_id')->whereColumn('reversal.legal_entity_id', 'e.legal_entity_id')->whereColumn('reversal.reversal_of_id', 'e.id')->where('reversal.status', 'posted'))
            ->get(['r.id as review_id', 'binding.binding as link', 'b.id as bank_id', 'b.legal_entity_id', 'b.currency as bank_currency', 'b.ledger_account_id',
                't.id as transaction_id', 't.bank_id as transaction_bank_id', 't.booked_on', 't.reference', 't.amount',
                'm.id as match_id', 'm.journal_line_id', 'e.id as entry_id', 'e.currency as entry_currency', 'e.transaction_date']);
        if ($rows->isEmpty()) {
            return [];
        }
        $roles = LedgerChart::keysByAccount($invoice->organization_id, $invoice->legal_entity_id);
        $entryIds = $rows->pluck('entry_id')->unique();
        // Every verified bank receipt has two lines. A wider footprint is ambiguous, not a reason to scan arbitrarily large journals.
        $lines = JournalLine::query()->where('organization_id', $invoice->organization_id)->whereIn('entry_id', $entryIds)->limit(2 * $entryIds->count() + 1)->get();
        if ($lines->count() !== 2 * $entryIds->count()) {
            return [];
        }
        $actualLines = $lines->groupBy('entry_id');
        $result = [];
        foreach ($rows as $row) {
            $lines = $actualLines->get((int) $row->entry_id);
            $bankLine = $lines?->first(fn (JournalLine $l): bool => $l->id === (int) $row->journal_line_id);
            $counterpart = $lines?->first(fn (JournalLine $l): bool => $l->id !== (int) $row->journal_line_id);
            if ($lines === null || $lines->count() !== 2 || ! $bankLine instanceof JournalLine || ! $counterpart instanceof JournalLine
                || $bankLine->ledger_account_id !== (int) $row->ledger_account_id || $bankLine->debit !== (string) $row->amount || ! Money::isZero($bankLine->credit)
                || ($roles[$counterpart->ledger_account_id] ?? null) !== 'receivable' || ! Money::isZero($counterpart->debit) || $counterpart->credit !== (string) $row->amount
                || ! Money::isPositive($bankLine->debit)) {
                continue;
            }
            $binding = hash('sha256', json_encode([
                $row->link, (int) $row->bank_id, (int) $row->legal_entity_id, $row->bank_currency, (int) $row->ledger_account_id,
                (int) $row->transaction_id, (int) $row->transaction_bank_id, $row->booked_on, $row->reference, (string) $row->amount,
                (int) $row->match_id, (int) $row->journal_line_id, (int) $row->entry_id, $row->entry_currency, $row->transaction_date,
            ], JSON_THROW_ON_ERROR));
            $result[(int) $row->review_id] = new ManualReceiptSource($binding, $bankLine->id, $counterpart->id, $counterpart->ledger_account_id, (string) $row->booked_on);
        }

        return $result;
    }

    /** @return numeric-string|null */
    public function received(Invoice $invoice, int $orderId, ?int $allowedPending = null): ?string
    {
        $evidence = $this->manualEvidence($invoice, $orderId, $allowedPending);
        if ($evidence === null) {
            return null;
        }
        $received = '0.0000';
        foreach ($evidence as $receipt) {
            $received = bcadd($received, $receipt->amount, 4);
        }

        $provider = $this->provider->forInvoice($invoice, $orderId);
        if ($provider === null) {
            return null;
        }
        foreach ($provider as $receipt) {
            $received = bcadd($received, $receipt->amount, 4);
        }

        return $received;
    }

    /** Exact currently verified sources for all allocations, not a payment status.
     * @return list<VerifiedManualReceiptEvidence>|null
     */
    public function manualEvidence(Invoice $invoice, int $orderId, ?int $allowedPending = null): ?array
    {
        $pending = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)->where('status', 'pending')
            ->when($allowedPending !== null, fn ($q) => $q->where('id', '<>', $allowedPending))->exists();
        if ($pending) {
            return null;
        }
        $allocations = $invoice->allocations()->where('organization_id', $invoice->organization_id)->with('payment')->limit(101)->get();
        $provider = $this->provider->forInvoice($invoice, $orderId);
        if ($provider === null) {
            return null;
        }
        $providerIds = array_map(fn (VerifiedProviderReceiptEvidence $receipt): int => $receipt->paymentId, $provider);
        if ($allocations->count() > 100 || count($providerIds) !== $allocations->filter(fn ($allocation) => in_array($allocation->payment_id, $providerIds, true))->count()) {
            return null;
        }
        $allocations = $allocations->reject(fn ($allocation) => in_array($allocation->payment_id, $providerIds, true))->values();
        $verified = VerifiedReceipt::query()->where('organization_id', $invoice->organization_id)->where('invoice_id', $invoice->id)
            ->limit(101)->get()->keyBy('payment_id');
        $reviews = OrderReceiptReview::query()->where('organization_id', $invoice->organization_id)->where('order_id', $orderId)
            ->where('invoice_id', $invoice->id)->where('status', 'approved')->limit(101)->get()->keyBy('bank_transaction_id');
        if ($allocations->count() > 100 || $allocations->count() !== $verified->count() || $verified->count() !== $reviews->count()) {
            return null;
        }
        if ($allocations->isEmpty()) {
            return [];
        }
        $currentSources = $this->sources($invoice, array_values($reviews->map(fn (OrderReceiptReview $review): int => $review->id)->all()));
        $allocationCounts = DB::table('allocations')->where('organization_id', $invoice->organization_id)->whereIn('payment_id', $allocations->pluck('payment_id'))
            ->selectRaw('payment_id, count(*) as matches')->groupBy('payment_id')->pluck('matches', 'payment_id');
        $evidence = [];
        foreach ($allocations as $allocation) {
            $payment = $allocation->payment;
            $receipt = $verified->get($allocation->payment_id);
            $review = $receipt === null ? null : $reviews->get($receipt->bank_transaction_id);
            $source = $review === null ? null : ($currentSources[$review->id] ?? null);
            if ($payment === null || $receipt === null || $review === null || $source === null || $receipt->source_kind !== 'bank_statement'
                || $receipt->bank_match_id !== $review->bank_match_id || $receipt->journal_entry_id !== $review->journal_entry_id || $receipt->journal_line_id !== $source->bankLineId
                || $receipt->verified_by !== $review->reviewer_id || $payment->recorded_by !== $review->reviewer_id || $review->decided_at === null
                || $receipt->verified_at->isBefore($review->decided_at) || $receipt->verified_at->isFuture() || $payment->paid_on->toDateString() !== $source->bookedOn
                || (int) ($allocationCounts[$payment->id] ?? 0) !== 1
                || $payment->organization_id !== $invoice->organization_id || $payment->entry_id !== $receipt->journal_entry_id
                || $payment->account_id !== $invoice->account_id || $payment->legal_entity_id !== $invoice->legal_entity_id
                || $payment->currency !== $invoice->currency || $payment->method !== 'bank'
                || $payment->amount !== $review->amount || ! is_numeric($allocation->amount) || bccomp($allocation->amount, '0', 4) <= 0 || $allocation->amount !== $review->amount
                || ! $this->approvedReview($review, $invoice)
                || ! hash_equals($review->source_binding, $source->binding)) {
                return null;
            }
            $verifiedAt = $receipt->verified_at->copy()->utc()->format('Y-m-d\TH:i:s.u\Z');
            $digest = hash('sha256', json_encode(['verified_manual_receipt_v1', $invoice->organization_id, $orderId, $invoice->id, $allocation->id, $payment->id, $receipt->id, $review->id, $receipt->bank_transaction_id, $receipt->bank_match_id, $receipt->journal_entry_id, $source->bankLineId, $source->receivableLineId, $source->receivableAccountId, $allocation->amount, $payment->currency, $verifiedAt, $review->binding, $source->binding], JSON_THROW_ON_ERROR));
            $evidence[] = new VerifiedManualReceiptEvidence($receipt->id, $allocation->amount, $source->receivableAccountId, $verifiedAt, $digest);
        }

        usort($evidence, fn (VerifiedManualReceiptEvidence $a, VerifiedManualReceiptEvidence $b): int => strcmp($a->verifiedAt, $b->verifiedAt) ?: ($a->receiptId <=> $b->receiptId));

        return $evidence;
    }
}

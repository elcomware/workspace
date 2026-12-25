<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\Approvals;
use DateTimeImmutable;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\OrderRefundReservation;
use Modules\Finance\Models\OrderRefundReservationDecision;
use Modules\Finance\Models\OrderRefundReturnDecision;
use Modules\Finance\Models\OrderRefundReturnReview;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;

/** Exact outgoing bank evidence and protected independent approval, not a payment initiation. */
final class OrderRefundReturnEvidence
{
    public function __construct(private readonly Approvals $approvals) {}

    public function source(OrderRefundReservation $reservation, VerifiedManualReceiptEvidence $original, int $bankId, int $transactionId, bool $locked): ?ManualReturnBankEvidence
    {
        $orgId = $reservation->organization_id;
        if ($original->receiptId !== $reservation->receipt_id || $original->amount !== $reservation->source_amount || ! hash_equals($original->digest, $reservation->source_digest) || ! is_numeric($reservation->amount)) {
            return null;
        }
        $reservationDecision = OrderRefundReservationDecision::query()->where('organization_id', $orgId)->where('reservation_id', $reservation->id)->first();
        if ($reservationDecision === null || $reservationDecision->outcome !== 'approved') {
            return null;
        }
        $originalReceipt = VerifiedReceipt::query()->where('organization_id', $orgId)->whereKey($original->receiptId)->first();
        $originalEntry = $originalReceipt === null ? null : JournalEntry::query()->ofEntity($orgId, $reservation->seller_id)->whereKey($originalReceipt->journal_entry_id)->first();
        $banks = BankAccount::query()->ofEntity($orgId, $reservation->seller_id)->whereKey($bankId);
        $bank = ($locked ? $banks->lockForUpdate() : $banks)->first();
        $transactions = BankTransaction::query()->where('organization_id', $orgId)->where('bank_id', $bankId)->whereKey($transactionId);
        $transaction = ($locked ? $transactions->lockForUpdate() : $transactions)->first();
        if ($originalEntry === null || $bank === null || $transaction === null || $transaction->entry_id === null || $bank->currency !== $reservation->currency
            || $transaction->amount !== bcsub('0', $reservation->amount, 4) || $transaction->booked_on->lt($originalEntry->transaction_date) || $transaction->booked_on->toDateString() < $reservationDecision->decided_at->toDateString() || trim($transaction->reference) === '' || $transaction->booked_on->isFuture() || $transaction->id === $originalReceipt->bank_transaction_id) {
            return null;
        }
        if (BankTransaction::query()->where('organization_id', $orgId)->where('bank_id', $bankId)->whereKeyNot($transactionId)->where('booked_on', $transaction->booked_on->toDateString())->where('amount', $transaction->amount)->whereRaw('lower(trim(reference)) = lower(?)', [trim($transaction->reference)])->exists()) {
            return null;
        }
        $matches = BankTransactionMatch::query()->where('organization_id', $orgId)->where('bank_transaction_id', $transactionId);
        $match = ($locked ? $matches->lockForUpdate() : $matches)->first();
        $entries = JournalEntry::query()->ofEntity($orgId, $reservation->seller_id)->whereKey($transaction->entry_id);
        $entry = ($locked ? $entries->lockForUpdate() : $entries)->first();
        if ($match === null || $entry === null || $entry->id === $originalEntry->id || $entry->currency !== $reservation->currency || $entry->status !== 'posted' || $entry->posted_by === null || $entry->posted_at === null
            || $entry->reversal_of_id !== null || $entry->transaction_date->toDateString() !== $transaction->booked_on->toDateString() || $match->matched_at->isBefore($entry->posted_at) || $match->matched_at->isFuture()
            || JournalEntry::query()->ofEntity($orgId, $reservation->seller_id)->where('reversal_of_id', $entry->id)->where('status', 'posted')->exists()
            || Payment::query()->where('organization_id', $orgId)->where('entry_id', $entry->id)->exists()
            || Invoice::query()->where('organization_id', $orgId)->where('entry_id', $entry->id)->exists()
            || VerifiedReceipt::query()->where('organization_id', $orgId)->where('journal_entry_id', $entry->id)->exists()) {
            return null;
        }
        $linesQuery = $entry->lines()->where('organization_id', $orgId)->limit(3);
        $lines = ($locked ? $linesQuery->lockForUpdate() : $linesQuery)->get();
        $credit = $lines->firstWhere('id', $match->journal_line_id);
        $debit = $lines->firstWhere('ledger_account_id', $original->receivableAccountId);
        $account = LedgerAccount::query()->ofEntity($orgId, $reservation->seller_id)->whereKey($bank->ledger_account_id)->first();
        if ($lines->count() !== 2 || $credit === null || $debit === null || $credit->id === $debit->id || $credit->ledger_account_id !== $bank->ledger_account_id
            || $account === null || $account->category !== 'asset' || (LedgerChart::keysByAccount($orgId, $reservation->seller_id)[$bank->ledger_account_id] ?? null) !== 'cash' || $credit->credit !== $reservation->amount || $credit->debit !== '0.0000' || $debit->debit !== $reservation->amount || $debit->credit !== '0.0000') {
            return null;
        }
        $binding = hash('sha256', json_encode(['manual_bank_return_v1', $orgId, $reservation->id, $reservation->binding, $original->digest, $bank->id, $bank->legal_entity_id, $bank->currency, $bank->ledger_account_id,
            $transaction->id, $transaction->booked_on->toDateString(), $transaction->reference, $transaction->amount, $match->id, $match->matched_by, $match->matched_at->copy()->utc()->format('Y-m-d\\TH:i:sP'),
            $entry->id, $entry->currency, $entry->transaction_date->toDateString(), $entry->posted_by, $entry->posted_at->copy()->utc()->format('Y-m-d\\TH:i:sP'), $credit->id, $credit->ledger_account_id, $credit->credit, $debit->id, $debit->ledger_account_id, $debit->debit], JSON_THROW_ON_ERROR));

        return new ManualReturnBankEvidence($bank->id, $transaction->id, $match->id, $entry->id, $credit->id, $debit->id, $entry->posted_by, $match->matched_by, $transaction->booked_on->toDateString(), $transaction->reference, $binding);
    }

    public static function binding(OrderRefundReturnReview $r): string
    {
        $encrypted = $r->getAttributes();

        return hash('sha256', json_encode(['manual_return_review_v1', $r->organization_id, $r->request_id, $r->reservation_id, $r->bank_id, $r->bank_transaction_id, $r->bank_match_id,
            $r->journal_entry_id, $r->bank_line_id, $r->receivable_line_id, $r->currency, $r->amount, $r->reservation_binding, $r->source_binding, $encrypted['payee'] ?? null, $encrypted['evidence'] ?? null,
            $r->requester_id, $r->requester_user_id, $r->reviewer_id, $r->reviewer_user_id, $r->requested_at->copy()->utc()->format('Y-m-d\\TH:i:sP')], JSON_THROW_ON_ERROR));
    }

    public function state(OrderRefundReturnReview $r, ?OrderRefundReturnDecision $decision): ?string
    {
        if (! hash_equals($r->binding, self::binding($r)) || $r->requester_id === $r->reviewer_id || $r->requester_user_id === $r->reviewer_user_id || $r->requested_at->isFuture()) {
            return null;
        }
        $approval = $this->approvals->configurationState($r->organization_id, $r->approval_id, $r->binding);
        if ($approval === null || $approval['requesterId'] !== $r->requester_id || $approval['reviewerId'] !== $r->reviewer_id || $approval['authorUserId'] !== $r->requester_user_id) {
            return null;
        }
        if ($decision === null) {
            return $approval['status'] === 'pending' && $approval['decidedAt'] === null ? 'pending' : null;
        }
        $at = $approval['decidedAt'] === null ? false : DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i:sP', $approval['decidedAt']);
        if ($decision->organization_id !== $r->organization_id || $decision->review_id !== $r->id || $decision->reviewer_id !== $r->reviewer_id || $decision->reviewer_user_id !== $r->reviewer_user_id || ! in_array($decision->outcome, ['approved', 'declined'], true)
            || $approval['status'] !== ($decision->outcome === 'approved' ? 'approved' : 'rejected') || $at === false || $at->getTimestamp() > $decision->decided_at->getTimestamp()
            || $decision->decided_at->isBefore($r->requested_at) || $decision->decided_at->isFuture()) {
            return null;
        }

        return $decision->outcome;
    }

    public function matches(OrderRefundReturnReview $review, OrderRefundReservation $reservation, ManualReturnBankEvidence $source): bool
    {
        return $review->reservation_id === $reservation->id && $review->organization_id === $reservation->organization_id && $review->currency === $reservation->currency && $review->amount === $reservation->amount
            && hash_equals($review->reservation_binding, $reservation->binding) && hash_equals($review->source_binding, $source->binding)
            && $review->bank_id === $source->bankId && $review->bank_transaction_id === $source->transactionId && $review->bank_match_id === $source->matchId && $review->journal_entry_id === $source->entryId
            && $review->bank_line_id === $source->bankLineId && $review->receivable_line_id === $source->receivableLineId && $review->reviewer_id !== $source->postedBy && $review->reviewer_id !== $source->matchedBy;
    }
}

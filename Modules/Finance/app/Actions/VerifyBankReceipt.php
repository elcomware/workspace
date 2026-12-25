<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\LedgerChart;
use Modules\Finance\Services\Money;
use Modules\Finance\Services\OrderReceiptAuthority;
use Modules\Finance\Services\SettlementAmount;

/** Internal Finance verification of an independently matched bank receipt; does not post a second journal. */
final class VerifyBankReceipt
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly ReferenceNumbers $numbers,
        private readonly AllocatePayment $allocate,
        private readonly OrderReceiptAuthority $orderReceipts,
    ) {}

    /** @param array{entity_id:int, account_id:int, currency:string, amount:string, minor_units:int} $expected */
    public function handle(Organization $organization, User $user, int $invoiceId, int $bankId, int $transactionId, array $expected, ?int $orderReviewId = null): Payment
    {
        $this->actor($user, $organization);
        if (DB::getDriverName() !== 'pgsql') {
            throw ValidationException::withMessages(['amount' => __('Verified settlement requires fixed-precision storage.')]);
        }
        $amount = SettlementAmount::positive($expected['amount']);
        // Minor unit policy belongs to the accepted offer/invoice configuration, not a
        // guessed default. Four storage decimals are supported, but never rounded.
        $digits = $expected['minor_units'];
        if ($digits < 0 || $digits > 4 || bccomp($amount, bcadd($amount, '0', $digits), 4) !== 0) {
            throw ValidationException::withMessages(['amount' => __('The amount exceeds the approved currency precision.')]);
        }

        return DB::transaction(function () use ($organization, $user, $invoiceId, $bankId, $transactionId, $expected, $amount, $orderReviewId): Payment {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            $actor = $this->access->lockGlobalPermission($organization, $this->actor($user, $organization), 'finance.manage');
            $bank = BankAccount::query()->ofEntity($organization->id, $expected['entity_id'])->whereKey($bankId)->lockForUpdate()->firstOrFail();
            $transaction = BankTransaction::query()->where('organization_id', $organization->id)->where('bank_id', $bank->id)->whereKey($transactionId)->lockForUpdate()->firstOrFail();
            $match = BankTransactionMatch::query()->where('organization_id', $organization->id)->where('bank_transaction_id', $transaction->id)->first();
            if ($match === null || $transaction->entry_id === null) {
                $this->invalid();
            }
            $entry = JournalEntry::query()->ofEntity($organization->id, $bank->legal_entity_id)->whereKey($transaction->entry_id)->lockForUpdate()->firstOrFail();
            $line = JournalLine::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)->whereKey($match->journal_line_id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::query()->where('organization_id', $organization->id)->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            if (! $this->orderReceipts->allows($invoice, $orderReviewId, $bankId, $transactionId, $amount)) {
                $this->invalid();
            }
            $entity = $this->entities->find($organization->id, $bank->legal_entity_id);
            $reversed = JournalEntry::query()->ofEntity($organization->id, $bank->legal_entity_id)->where('reversal_of_id', $entry->id)->where('status', 'posted')->exists();
            if ($entity === null || $entity->currency !== $expected['currency']
                || $invoice->legal_entity_id !== $bank->legal_entity_id || $invoice->account_id !== $expected['account_id']
                || $invoice->currency !== $expected['currency'] || $bank->currency !== $expected['currency'] || $entry->currency !== $expected['currency']
                || $entry->status !== 'posted' || $entry->reversal_of_id !== null || $reversed
                || $line->ledger_account_id !== $bank->ledger_account_id || ! Money::isZero($line->credit)
                || Money::cmp($line->debit, $amount) !== 0 || Money::cmp($transaction->amount, $amount) !== 0
                || ! $entry->transaction_date->isSameDay($transaction->booked_on)
                || $transaction->booked_on->lt($invoice->issued_on)) {
                $this->invalid();
            }
            // A matched bank debit alone is not a client settlement: the exact opposite
            // line must already be posted to the entity's configured trade receivables.
            $lines = $entry->lines()->where('organization_id', $organization->id)->get();
            $counterpart = $lines->first(fn (JournalLine $candidate): bool => $candidate->id !== $line->id);
            $roles = LedgerChart::keysByAccount($organization->id, $bank->legal_entity_id);
            if ($lines->count() !== 2 || $counterpart === null || ($roles[$counterpart->ledger_account_id] ?? null) !== 'receivable'
                || ! Money::isZero($counterpart->debit) || Money::cmp($counterpart->credit, $amount) !== 0) {
                $this->invalid();
            }

            $verified = VerifiedReceipt::query()->where('organization_id', $organization->id)->where('bank_transaction_id', $transaction->id)->first();
            if ($verified !== null) {
                $payment = Payment::query()->where('organization_id', $organization->id)->whereKey($verified->payment_id)->with('allocations')->firstOrFail();
                $allocation = $payment->allocations->first();
                if ($verified->source_kind !== 'bank_statement' || $verified->invoice_id !== $invoice->id
                    || $verified->journal_entry_id !== $entry->id || $verified->journal_line_id !== $line->id || $verified->bank_match_id !== $match->id
                    || $payment->entry_id !== $entry->id || $payment->method !== 'bank' || $payment->account_id !== $invoice->account_id
                    || $payment->legal_entity_id !== $invoice->legal_entity_id || $payment->currency !== $invoice->currency || $payment->amount !== $amount
                    || $payment->allocations->count() !== 1 || $allocation?->invoice_id !== $invoice->id || $allocation->amount !== $amount) {
                    $this->invalid();
                }

                return $payment;
            }

            if ($this->orderReceipts->blocksNewManualAllocation($invoice)) {
                throw ValidationException::withMessages(['receipt' => __('Online checkout is unresolved. Keep the bank evidence pending for reconciliation.')]);
            }

            if (! in_array($invoice->status, ['issued', 'partially_paid'], true)
                || Payment::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)->exists()
                || Payment::query()->where('organization_id', $organization->id)->whereRaw('lower(trim(external_reference)) = lower(?)', [trim($transaction->reference)])->exists()) {
                // A historical receipt with a matching ref or already used journal entry
                // needs reconciliation instead of a duplicate allocation.
                $this->invalid();
            }

            $payment = Payment::create([
                'organization_id' => $organization->id,
                'legal_entity_id' => $invoice->legal_entity_id,
                'account_id' => $invoice->account_id,
                'reference' => $this->numbers->next($organization->id, 'receipt', $transaction->booked_on->toDateString()),
                'external_reference' => null, // authoritative identity is the scoped bank transaction, not free text
                'paid_on' => $transaction->booked_on->toDateString(),
                'method' => 'bank',
                'currency' => $invoice->currency,
                'amount' => $amount,
                'entry_id' => $entry->id,
                'recorded_by' => $actor->id,
            ]);
            $this->allocate->handle($organization, $actor, $payment, $invoice, $amount, $orderReviewId);
            $receipt = VerifiedReceipt::create([
                'organization_id' => $organization->id,
                'source_kind' => 'bank_statement',
                'bank_transaction_id' => $transaction->id,
                'bank_match_id' => $match->id,
                'journal_line_id' => $line->id,
                'journal_entry_id' => $entry->id,
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'verified_by' => $actor->id,
                'verified_at' => now(),
            ]);
            $this->audit->record($organization, $actor, 'finance.receipt.verified', 'verified_receipt', $receipt->id, [
                'payment_id' => $payment->id,
                'invoice_id' => $invoice->id,
                'bank_transaction_id' => $transaction->id,
                'journal_entry_id' => $entry->id,
                'amount' => $amount,
                'currency' => $invoice->currency,
            ]);

            return $payment;
        });
    }

    private function actor(User $user, Organization $organization): Membership
    {
        $actor = $this->access->activeMembership($user, $organization);
        abort_unless($user->hasVerifiedEmail() && $actor instanceof Membership && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);

        return $actor;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['amount' => __('The settlement evidence does not match this invoice. Finance review is required.')]);
    }
}

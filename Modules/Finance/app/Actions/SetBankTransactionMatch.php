<?php

namespace Modules\Finance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\JournalLine;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Models\VerifiedReceipt;
use Modules\Finance\Services\Money;

final class SetBankTransactionMatch
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
    ) {}

    public function match(Organization $organization, User $user, int $entityId, int $bankId, int $transactionId, int $lineId): BankTransactionMatch
    {
        $this->actor($user, $organization);

        try {
            return DB::transaction(function () use ($organization, $user, $entityId, $bankId, $transactionId, $lineId): BankTransactionMatch {
                [$bank, $transaction] = $this->lockTransaction($organization->id, $entityId, $bankId, $transactionId);
                if ($transaction->entry_id !== null || $this->current($organization->id, $transactionId) !== null) {
                    $this->conflict();
                }

                // Read only the parent pointer first. Recheck it under the locks: reversal takes
                // the original journal-entry lock before writing the reversing entry.
                $candidate = JournalLine::query()->where('organization_id', $organization->id)->whereKey($lineId)->firstOrFail();
                $entry = JournalEntry::query()->ofEntity($organization->id, $entityId)->whereKey($candidate->entry_id)->lockForUpdate()->firstOrFail();
                $line = JournalLine::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)->whereKey($lineId)->lockForUpdate()->firstOrFail();
                $actor = $this->actor($user, $organization);
                $entity = $this->entities->find($organization->id, $entityId);
                abort_if($entity === null, 404);
                $reversed = JournalEntry::query()->ofEntity($organization->id, $entityId)
                    ->where('reversal_of_id', $entry->id)->where('status', 'posted')->exists();

                abort_unless($entry->status === 'posted' && $entry->reversal_of_id === null && ! $reversed
                    && $entry->currency === $entity->currency && $bank->currency === $entity->currency
                    && $line->ledger_account_id === $bank->ledger_account_id
                    && LedgerAccount::query()->ofEntity($organization->id, $entityId)->whereKey($bank->ledger_account_id)->exists()
                    && $entry->transaction_date->isSameDay($transaction->booked_on)
                    && $this->matchesSignedAmount($transaction, $line),
                    422, __('This journal line cannot be matched to the bank transaction.'));

                $lineUsed = BankTransactionMatch::query()->where('organization_id', $organization->id)->where('journal_line_id', $line->id)->exists();
                $legacyUsesEntry = BankTransaction::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)
                    ->whereNotExists(fn (Builder $matched) => $matched->selectRaw('1')->from('bank_transaction_matches')
                        ->whereColumn('bank_transaction_matches.organization_id', 'bank_transactions.organization_id')
                        ->whereColumn('bank_transaction_matches.bank_transaction_id', 'bank_transactions.id'))->exists();
                if ($lineUsed || $legacyUsesEntry) {
                    $this->conflict();
                }

                $match = BankTransactionMatch::create([
                    'organization_id' => $organization->id, 'bank_transaction_id' => $transaction->id,
                    'journal_line_id' => $line->id, 'matched_by' => $actor->id, 'matched_at' => now(),
                ]);
                $transaction->update(['entry_id' => $entry->id]);
                $this->record('matched', $organization, $actor, $match, $entry->id);

                return $match;
            });
        } catch (UniqueConstraintViolationException $failure) {
            if (in_array($failure->getCode(), ['23505', '23000'], true) && str_contains($failure->getSql(), 'bank_transaction_matches')) {
                $this->conflict();
            }

            throw $failure;
        }
    }

    public function unmatch(Organization $organization, User $user, int $entityId, int $bankId, int $transactionId, int $expectedMatchId): void
    {
        $this->actor($user, $organization);

        DB::transaction(function () use ($organization, $user, $entityId, $bankId, $transactionId, $expectedMatchId): void {
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();
            [, $transaction] = $this->lockTransaction($organization->id, $entityId, $bankId, $transactionId);
            $match = $this->current($organization->id, $transactionId);
            if ($match === null || $match->id !== $expectedMatchId || $transaction->entry_id === null) {
                $this->conflict();
            }
            $entry = JournalEntry::query()->ofEntity($organization->id, $entityId)->whereKey($transaction->entry_id)->lockForUpdate()->firstOrFail();
            $line = JournalLine::query()->where('organization_id', $organization->id)->where('entry_id', $entry->id)
                ->whereKey($match->journal_line_id)->lockForUpdate()->first();
            if ($line === null) {
                $this->conflict();
            }

            $actor = $this->actor($user, $organization);

            abort_if(VerifiedReceipt::query()->where('organization_id', $organization->id)->where('bank_match_id', $match->id)->exists(), 409, __('Review the verified receipt before changing this match.'));

            abort_if(DB::table('order_refund_adjustments')->where('organization_id', $organization->id)->where('bank_match_id', $match->id)->exists(), 409, __('Review the verified returned funds before changing this match.'));

            // Only the current association is removed. Journal records and append-only audit survive.
            $match->delete();
            $transaction->update(['entry_id' => null]);
            $this->record('unmatched', $organization, $actor, $match, $entry->id);
        });
    }

    private function matchesSignedAmount(BankTransaction $transaction, JournalLine $line): bool
    {
        $sign = Money::cmp($transaction->amount, '0');
        if ($sign > 0) {
            return Money::isPositive($line->debit) && Money::isZero($line->credit)
                && Money::cmp($transaction->amount, $line->debit) === 0;
        }

        return $sign < 0 && Money::isPositive($line->credit) && Money::isZero($line->debit)
            && Money::cmp(Money::abs($transaction->amount), $line->credit) === 0;
    }

    private function actor(User $user, Organization $organization): Membership
    {
        $actor = $this->access->activeMembership($user, $organization);
        abort_unless($actor instanceof Membership && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);

        return $actor;
    }

    /** @return array{BankAccount, BankTransaction} */
    private function lockTransaction(int $organizationId, int $entityId, int $bankId, int $transactionId): array
    {
        $bank = BankAccount::query()->ofEntity($organizationId, $entityId)->whereKey($bankId)->lockForUpdate()->firstOrFail();
        $transaction = BankTransaction::query()->where('organization_id', $organizationId)->where('bank_id', $bank->id)
            ->whereKey($transactionId)->lockForUpdate()->firstOrFail();

        return [$bank, $transaction];
    }

    private function current(int $organizationId, int $transactionId): ?BankTransactionMatch
    {
        return BankTransactionMatch::query()->where('organization_id', $organizationId)->where('bank_transaction_id', $transactionId)->first();
    }

    private function conflict(): never
    {
        abort(409, __('This bank transaction or journal line already has a link, or the match has changed. Refresh and review it again.'));
    }

    private function record(string $verb, Organization $organization, Membership $actor, BankTransactionMatch $match, int $entryId): void
    {
        $this->audit->record($organization, $actor, 'finance.bank_transaction.'.$verb, 'bank_transaction', $match->bank_transaction_id, [
            'match_id' => $match->id, 'bank_transaction_id' => $match->bank_transaction_id,
            'journal_line_id' => $match->journal_line_id, 'journal_entry_id' => $entryId,
        ]);
    }
}

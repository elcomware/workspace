<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\BankTransaction;
use Modules\Finance\Models\BankTransactionMatch;
use Modules\Finance\Models\LedgerAccount;

final class BankMatchCandidates
{
    public function __construct(private readonly AccessControl $access, private readonly LegalEntities $entities) {}

    /** @return array{rows: list<array{id: int, entryId: int, reference: string, description: string}>, next: int|null} */
    public function forTransaction(Organization $organization, User $user, int $entity, int $bankId, int $transactionId, int $after): array
    {
        abort_unless($this->access->activeMembership($user, $organization) !== null
            && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);
        $org = $organization->id;
        $bank = BankAccount::query()->ofEntity($org, $entity)->whereKey($bankId)->firstOrFail();
        $transaction = BankTransaction::query()->where('organization_id', $org)->where('bank_id', $bank->id)->whereKey($transactionId)->firstOrFail();
        $scope = $this->entities->find($org, $entity);
        abort_if($scope === null, 404);
        abort_if($transaction->entry_id !== null || BankTransactionMatch::query()->where('organization_id', $org)
            ->where('bank_transaction_id', $transactionId)->exists(), 409, __('This bank transaction or journal line already has a link, or the match has changed. Refresh and review it again.'));

        if (Money::isZero($transaction->amount) || $scope->currency !== $bank->currency
            || ! LedgerAccount::query()->ofEntity($org, $entity)->whereKey($bank->ledger_account_id)->exists()) {
            return ['rows' => [], 'next' => null];
        }

        $positive = Money::isPositive($transaction->amount);
        $results = DB::table('journal_lines as l')
            ->join('journal_entries as e', fn ($join) => $join->on('e.id', '=', 'l.entry_id')->on('e.organization_id', '=', 'l.organization_id'))
            ->where('l.organization_id', $org)->where('l.ledger_account_id', $bank->ledger_account_id)
            ->where('e.legal_entity_id', $entity)->where('e.status', 'posted')->whereNull('e.reversal_of_id')
            ->where('e.currency', $bank->currency)
            ->where('e.transaction_date', '>=', $transaction->booked_on->toDateString())
            ->where('e.transaction_date', '<', $transaction->booked_on->copy()->addDay()->toDateString())
            ->where($positive ? 'l.debit' : 'l.credit', Money::abs($transaction->amount))
            ->where($positive ? 'l.credit' : 'l.debit', '0.0000')
            ->whereNotExists(fn (Builder $used) => $used->selectRaw('1')->from('bank_transaction_matches as used')
                ->whereColumn('used.organization_id', 'l.organization_id')->whereColumn('used.journal_line_id', 'l.id'))
            ->whereNotExists(fn (Builder $reverse) => $reverse->selectRaw('1')->from('journal_entries as r')->where('r.status', 'posted')
                ->whereColumn('r.organization_id', 'e.organization_id')->whereColumn('r.legal_entity_id', 'e.legal_entity_id')->whereColumn('r.reversal_of_id', 'e.id'))
            ->whereNotExists(fn (Builder $legacy) => $legacy->selectRaw('1')->from('bank_transactions as previous')
                ->whereColumn('previous.organization_id', 'e.organization_id')->whereColumn('previous.entry_id', 'e.id')
                ->whereNotExists(fn (Builder $matched) => $matched->selectRaw('1')->from('bank_transaction_matches as known')
                    ->whereColumn('known.organization_id', 'previous.organization_id')->whereColumn('known.bank_transaction_id', 'previous.id')))
            ->where('l.id', '>', $after)->orderBy('l.id')->limit(21)
            ->get(['l.id', 'e.id as entry_id', 'e.reference', 'e.description']);
        $rows = $results->take(20)->map(static fn (object $row): array => [
            'id' => (int) $row->id, 'entryId' => (int) $row->entry_id,
            'reference' => (string) $row->reference, 'description' => (string) $row->description,
        ])->values()->all();

        return ['rows' => array_values($rows), 'next' => $results->count() > 20 ? $rows[19]['id'] : null];
    }
}

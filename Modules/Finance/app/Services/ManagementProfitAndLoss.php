<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A non-statutory management statement based only on posted period movements.
 *
 * @phpstan-type Period array{from: string, to: string}
 * @phpstan-type Drill array{section: 'ledger', entity: int, account: int, from: string, to: string}
 * @phpstan-type Amounts array{current: string, prior: string, variance: string}
 * @phpstan-type Row array{id: int, code: string, name: string, accountClass: int|null, category: string, current: string, prior: string, variance: string, ledger: array{current: Drill, prior: Drill}}
 * @phpstan-type Statement array{entity: array{id: int, name: string, currency: string}, period: Period, prior: Period, groups: array{income: list<Row>, expenses: list<Row>, unclassified: list<Row>}, totals: array{income: Amounts, expenses: Amounts, result: Amounts, unclassified: Amounts}, warnings: list<array{key: 'unclassified_accounts', count: int}>}
 */
final class ManagementProfitAndLoss
{
    /** @return Statement */
    public function forEntity(int $organizationId, LegalEntitySummary $entity, string $from, string $to): array
    {
        $priorFrom = Carbon::parse($from)->subYearNoOverflow()->toDateString();
        $priorTo = Carbon::parse($to)->subYearNoOverflow()->toDateString();
        $current = ['from' => $from, 'to' => $to];
        $prior = ['from' => $priorFrom, 'to' => $priorTo];

        // Keep both comparative periods in one statement and subject each
        // line to the same posted/entity criteria as the canonical ledger.
        $currentAfter = Carbon::parse($to)->addDay()->toDateString();
        $priorAfter = Carbon::parse($priorTo)->addDay()->toDateString();
        $accounts = DB::table('journal_lines as l')
            ->join('journal_entries as e', function ($join): void {
                $join->on('e.id', '=', 'l.entry_id')->on('e.organization_id', '=', 'l.organization_id');
            })
            ->join('ledger_accounts as a', function ($join): void {
                $join->on('a.id', '=', 'l.ledger_account_id')->on('a.organization_id', '=', 'l.organization_id')
                    ->on('a.legal_entity_id', '=', 'e.legal_entity_id');
            })
            ->where('l.organization_id', $organizationId)
            ->where('e.legal_entity_id', $entity->id)
            ->where('e.status', 'posted')
            ->where(function (Builder $where) use ($from, $currentAfter, $priorFrom, $priorAfter): void {
                $where->where(fn (Builder $q): Builder => $q->where('e.transaction_date', '>=', $from)->where('e.transaction_date', '<', $currentAfter))
                    ->orWhere(fn (Builder $q): Builder => $q->where('e.transaction_date', '>=', $priorFrom)->where('e.transaction_date', '<', $priorAfter));
            })
            ->where(fn (Builder $where): Builder => $where->whereIn('a.class', [6, 7, 8])->orWhereIn('a.category', ['income', 'expense']))
            ->groupBy('a.id', 'a.code', 'a.name', 'a.display_name', 'a.class', 'a.category')
            ->orderBy('a.code')
            ->selectRaw(
                'a.id, a.code, a.name, a.display_name, a.class, a.category,'
                .' SUM(CASE WHEN e.transaction_date >= ? AND e.transaction_date < ? THEN l.debit ELSE 0 END) AS current_debit,'
                .' SUM(CASE WHEN e.transaction_date >= ? AND e.transaction_date < ? THEN l.credit ELSE 0 END) AS current_credit,'
                .' SUM(CASE WHEN e.transaction_date >= ? AND e.transaction_date < ? THEN l.debit ELSE 0 END) AS prior_debit,'
                 .' SUM(CASE WHEN e.transaction_date >= ? AND e.transaction_date < ? THEN l.credit ELSE 0 END) AS prior_credit,'
                .' SUM(CASE WHEN e.currency <> ? THEN 1 ELSE 0 END) AS other_currency_count',
                [$from, $currentAfter, $from, $currentAfter, $priorFrom, $priorAfter, $priorFrom, $priorAfter, $entity->currency],
            )->get();

        $groups = ['income' => [], 'expenses' => [], 'unclassified' => []];
        $totals = array_fill_keys(['income', 'expenses', 'unclassified', 'result'], self::amounts('0.0000', '0.0000'));
        foreach ($accounts as $account) {
            // Entity settings can change currency after historical postings.
            // Do not silently convert or label those amounts in today's unit.
            if ((int) $account->other_currency_count > 0) {
                throw ValidationException::withMessages(['currency' => __('The selected periods contain posted amounts in a different currency from this entity. A combined result is not available.')]);
            }
            $class = $account->class === null ? null : (int) $account->class;
            $bucket = match (true) {
                in_array($class, [7, 8], true) && $account->category === 'income' => 'income',
                in_array($class, [6, 8], true) && $account->category === 'expense' => 'expenses',
                default => 'unclassified',
            };
            $currentNet = Money::sub(Money::of($account->current_credit), Money::of($account->current_debit));
            $priorNet = Money::sub(Money::of($account->prior_credit), Money::of($account->prior_debit));
            if ($bucket === 'expenses') {
                $currentNet = Money::negate($currentNet);
                $priorNet = Money::negate($priorNet);
            }
            $drill = ['section' => 'ledger', 'entity' => $entity->id, 'account' => (int) $account->id];
            $groups[$bucket][] = [
                'id' => (int) $account->id,
                'code' => (string) $account->code,
                'name' => (string) ($account->display_name ?? $account->name),
                'accountClass' => $class,
                'category' => (string) $account->category,
                'ledger' => ['current' => $drill + $current, 'prior' => $drill + $prior],
            ] + self::amounts($currentNet, $priorNet);
            $totals[$bucket] = self::amounts(Money::add($totals[$bucket]['current'], $currentNet), Money::add($totals[$bucket]['prior'], $priorNet));
        }
        $totals['result'] = self::amounts(
            Money::sub($totals['income']['current'], $totals['expenses']['current']),
            Money::sub($totals['income']['prior'], $totals['expenses']['prior']),
        );

        return [
            'entity' => ['id' => $entity->id, 'name' => $entity->name, 'currency' => $entity->currency],
            'period' => $current,
            'prior' => $prior,
            'groups' => $groups,
            'totals' => $totals,
            'warnings' => $groups['unclassified'] === [] ? [] : [['key' => 'unclassified_accounts', 'count' => count($groups['unclassified'])]],
        ];
    }

    /** @return Amounts */
    private static function amounts(string $current, string $prior): array
    {
        return ['current' => $current, 'prior' => $prior, 'variance' => Money::sub($current, $prior)];
    }
}

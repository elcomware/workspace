<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\LedgerAccount;

/**
 * Non-statutory accounting position, grouped by the chart's stored categories.
 *
 * @phpstan-type Amounts array{current: string, prior: string, variance: string}
 * @phpstan-type Drill array{section: 'ledger', entity: int, account: int, from: string, to: string}
 * @phpstan-type Row array{key: string, id: int|null, code: string|null, name: string|null, accountClass: int|null, category: string|null, active: bool|null, ledger: array{current: Drill, prior: Drill}|null, current: string, prior: string, variance: string}
 * @phpstan-type Statement array{entity: array{id: int, name: string, currency: string}, asAt: string, priorAsAt: string, groups: array{assets: list<Row>, liabilities: list<Row>, equity: list<Row>, untransferredResult: list<Row>, unclassified: list<Row>}, totals: array{assets: Amounts, liabilities: Amounts, equity: Amounts, untransferredResult: Amounts, unclassified: Amounts, totalEquity: Amounts, liabilitiesAndEquity: Amounts, difference: Amounts}, balanced: array{current: bool, prior: bool}, warnings: list<array{key: 'unclassified_accounts', count: int}>}
 */
final class ManagementBalanceSheet
{
    public function __construct(private readonly LedgerReports $reports) {}

    /** @return Statement */
    public function forEntity(int $organizationId, LegalEntitySummary $entity, string $asAt): array
    {
        $date = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $asAt) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $asAt) : false;
        if ($date === false || $date->format('Y-m-d') !== $asAt || $asAt < '0002-01-01' || $asAt > now()->toDateString()) {
            throw ValidationException::withMessages(['as_at' => __('Choose a valid balance sheet date no later than today.')]);
        }
        $prior = Carbon::instance($date)->subYearNoOverflow();
        $priorAsAt = $prior->toDateString();
        // The ledger's opening is everything through the comparison date. Its movement
        // is everything after that date through the selected date, in the same statement.
        $sums = $this->reports->sums($organizationId, $entity->id, $prior->addDay()->toDateString(), $asAt, $entity->currency);
        $accounts = LedgerAccount::query()->ofEntity($organizationId, $entity->id)
            ->whereIntegerInRaw('id', array_keys($sums))->orderBy('code')->get();
        $groups = ['assets' => [], 'liabilities' => [], 'equity' => [], 'untransferredResult' => [], 'unclassified' => []];
        $totals = array_fill_keys(['assets', 'liabilities', 'equity', 'untransferredResult', 'unclassified'], self::amounts('0.0000', '0.0000'));
        $unresolved = ['current' => false, 'prior' => false];

        foreach ($accounts as $account) {
            $row = $sums[$account->id];
            unset($sums[$account->id]);
            $class = $account->class;
            $positionClass = in_array($class, [1, 2, 3, 4, 5], true);
            $bucket = match (true) {
                $positionClass && $account->category === 'asset' => 'assets',
                $positionClass && $account->category === 'liability' => 'liabilities',
                $positionClass && $account->category === 'equity' => 'equity',
                in_array($class, [6, 8], true) && $account->category === 'expense',
                in_array($class, [7, 8], true) && $account->category === 'income' => 'untransferredResult',
                default => 'unclassified',
            };
            $values = self::net($row, in_array($bucket, ['liabilities', 'equity', 'untransferredResult'], true));
            $drill = ['section' => 'ledger', 'entity' => $entity->id, 'account' => $account->id];
            $groups[$bucket][] = [
                'key' => 'account-'.$account->id,
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->display_name ?? $account->name,
                'accountClass' => $class,
                'category' => $account->category,
                'active' => $account->active,
                'ledger' => [
                    'current' => $drill + ['from' => $asAt, 'to' => $asAt],
                    'prior' => $drill + ['from' => $priorAsAt, 'to' => $priorAsAt],
                ],
            ] + $values;
            $totals[$bucket] = self::add($totals[$bucket], $values);
            if ($bucket === 'unclassified') {
                self::markUnresolved($unresolved, $row);
            }
        }

        // Do not silently drop a legacy line attached to an out-of-scope or missing account.
        // No other-entity account metadata or ledger link is exposed.
        ksort($sums);
        $position = 0;
        foreach ($sums as $row) {
            $values = self::net($row, false);
            $groups['unclassified'][] = [
                'key' => 'unclassified-'.(++$position), 'id' => null, 'code' => null, 'name' => null, 'accountClass' => null, 'category' => null, 'active' => null, 'ledger' => null,
            ] + $values;
            $totals['unclassified'] = self::add($totals['unclassified'], $values);
            self::markUnresolved($unresolved, $row);
        }

        $totalEquity = self::add($totals['equity'], $totals['untransferredResult']);
        $liabilitiesAndEquity = self::add($totals['liabilities'], $totalEquity);
        $difference = self::amounts(
            Money::sub($totals['assets']['current'], $liabilitiesAndEquity['current']),
            Money::sub($totals['assets']['prior'], $liabilitiesAndEquity['prior']),
        );

        return [
            'entity' => ['id' => $entity->id, 'name' => $entity->name, 'currency' => $entity->currency],
            'asAt' => $asAt,
            'priorAsAt' => $priorAsAt,
            'groups' => $groups,
            'totals' => $totals + ['totalEquity' => $totalEquity, 'liabilitiesAndEquity' => $liabilitiesAndEquity, 'difference' => $difference],
            'balanced' => [
                'current' => ! $unresolved['current'] && Money::isZero($difference['current']),
                'prior' => ! $unresolved['prior'] && Money::isZero($difference['prior']),
            ],
            'warnings' => $groups['unclassified'] === [] ? [] : [['key' => 'unclassified_accounts', 'count' => count($groups['unclassified'])]],
        ];
    }

    /** @param array{open_debit: string, open_credit: string, move_debit: string, move_credit: string} $row
     * @return Amounts
     */
    private static function net(array $row, bool $creditNormal): array
    {
        $prior = Money::sub($row['open_debit'], $row['open_credit']);
        $current = Money::add($prior, Money::sub($row['move_debit'], $row['move_credit']));

        return $creditNormal ? self::amounts(Money::negate($current), Money::negate($prior)) : self::amounts($current, $prior);
    }

    /**
     * @param  array{current: bool, prior: bool}  $unresolved
     * @param  array{open_debit: string, open_credit: string, move_debit: string, move_credit: string}  $row
     */
    private static function markUnresolved(array &$unresolved, array $row): void
    {
        $unresolved['prior'] = $unresolved['prior'] || ! Money::isZero($row['open_debit']) || ! Money::isZero($row['open_credit']);
        $unresolved['current'] = $unresolved['current'] || $unresolved['prior'] || ! Money::isZero($row['move_debit']) || ! Money::isZero($row['move_credit']);
    }

    /** @return Amounts */
    private static function amounts(string $current, string $prior): array
    {
        return ['current' => $current, 'prior' => $prior, 'variance' => Money::sub($current, $prior)];
    }

    /**
     * @param  Amounts  $first
     * @param  Amounts  $second
     * @return Amounts
     */
    private static function add(array $first, array $second): array
    {
        return self::amounts(Money::add($first['current'], $second['current']), Money::add($first['prior'], $second['prior']));
    }
}

<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntities;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Modules\Finance\Models\LedgerAccount;
use stdClass;

/**
 * Balances, the general ledger and the trial balance of one legal entity.
 * Sums are computed in the database; amounts are exact decimal strings.
 */
final class LedgerReports
{
    public function __construct(private readonly LegalEntities $entities) {}

    private function expectedCurrency(int $organizationId, int $entityId): string
    {
        $entity = $this->entities->find($organizationId, $entityId);
        abort_if($entity === null, 404);

        return $entity->currency;
    }

    /** @param iterable<string> $currencies */
    private function assertCurrency(iterable $currencies, string $expected, int $entityId, ?string $from, string $through, ?int $accountId = null): void
    {
        $different = [];
        foreach ($currencies as $currency) {
            if ($currency !== $expected) {
                $different[] = $currency;
            }
        }
        if ($different !== []) {
            $different = array_values(array_unique($different));
            sort($different);

            throw new ReportCurrencyMismatch($entityId, $expected, $different, $from, $through, $accountId);
        }
    }

    private function checkLedgerCurrency(int $organizationId, int $entityId, int $accountId, string $to, string $expected): void
    {
        $currencies = $this->lines($organizationId, $entityId)->where('l.ledger_account_id', $accountId)
            ->where('e.transaction_date', '<', self::next($to))->distinct()->pluck('e.currency');

        $this->assertCurrency($currencies, $expected, $entityId, null, $to, $accountId);
    }

    /** Posted lines of one entity (drafts and discarded entries never count). */
    private function lines(int $organizationId, int $entityId): Builder
    {
        return DB::table('journal_lines as l')
            ->join('journal_entries as e', function ($join): void {
                $join->on('e.id', '=', 'l.entry_id')->on('e.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organizationId)
            ->where('e.legal_entity_id', $entityId)
            ->where('e.status', 'posted');
    }

    /** The day after, so "up to and including" can be written as a strict comparison that also holds for stored timestamps. */
    private static function next(string $date): string
    {
        return Carbon::parse($date)->addDay()->toDateString();
    }

    /**
     * Opening balance (before `$from`), movements (`$from` to `$to`) and closing balance per account.
     * Accounts without any posting are left out.
     *
     * @return array<int, array{open_debit: string, open_credit: string, move_debit: string, move_credit: string}> by account id
     */
    public function sums(int $organizationId, int $entityId, string $from, string $to, ?string $expectedCurrency = null): array
    {
        $expected = $expectedCurrency ?? $this->expectedCurrency($organizationId, $entityId);
        $after = self::next($to);
        $rows = $this->lines($organizationId, $entityId)
            ->where('e.transaction_date', '<', $after)
            ->groupBy('l.ledger_account_id', 'e.currency')
            ->selectRaw(
                'l.ledger_account_id as account_id, e.currency,'
                .' SUM(CASE WHEN e.transaction_date < ? THEN l.debit ELSE 0 END) as open_debit,'
                .' SUM(CASE WHEN e.transaction_date < ? THEN l.credit ELSE 0 END) as open_credit,'
                .' SUM(CASE WHEN e.transaction_date >= ? THEN l.debit ELSE 0 END) as move_debit,'
                .' SUM(CASE WHEN e.transaction_date >= ? THEN l.credit ELSE 0 END) as move_credit',
                [$from, $from, $from, $from],
            )
            ->get();

        $this->assertCurrency($rows->pluck('currency'), $expected, $entityId, null, $to);

        $sums = [];
        foreach ($rows as $row) {
            $sums[(int) $row->account_id] = [
                'open_debit' => Money::of($row->open_debit),
                'open_credit' => Money::of($row->open_credit),
                'move_debit' => Money::of($row->move_debit),
                'move_credit' => Money::of($row->move_credit),
            ];
        }

        return $sums;
    }

    /**
     * The trial balance (Balance générale): one row per account that has postings, by class.
     *
     * @return array{rows: list<array<string, mixed>>, classes: list<array<string, mixed>>, totals: array<string, string>, balanced: bool}
     */
    public function trialBalance(int $organizationId, int $entityId, string $asAt, string $yearStart, bool $hideEmpty = true, ?string $expectedCurrency = null): array
    {
        $sums = $this->sums($organizationId, $entityId, $yearStart, $asAt, $expectedCurrency);
        $accounts = LedgerAccount::query()->ofEntity($organizationId, $entityId)->orderBy('code')->get();

        $rows = [];
        $classes = [];
        $totals = array_fill_keys(['open_debit', 'open_credit', 'move_debit', 'move_credit', 'close_debit', 'close_credit'], '0.0000');
        foreach ($accounts as $account) {
            $s = $sums[$account->id] ?? null;
            if ($s === null && ($hideEmpty || ! $account->postable)) {
                continue;
            }
            $s ??= ['open_debit' => '0.0000', 'open_credit' => '0.0000', 'move_debit' => '0.0000', 'move_credit' => '0.0000'];
            $open = Money::sub($s['open_debit'], $s['open_credit']);
            $close = Money::sub(Money::add($open, $s['move_debit']), $s['move_credit']);
            $row = [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->display_name ?? $account->name,
                'class' => $account->class ?? (int) substr($account->code, 0, 1),
                'open_debit' => Money::isPositive($open) ? $open : '0.0000',
                'open_credit' => Money::cmp($open, '0') < 0 ? Money::negate($open) : '0.0000',
                'move_debit' => $s['move_debit'],
                'move_credit' => $s['move_credit'],
                'close_debit' => Money::isPositive($close) ? $close : '0.0000',
                'close_credit' => Money::cmp($close, '0') < 0 ? Money::negate($close) : '0.0000',
            ];
            $rows[] = $row;
            $bucket = $row['class'];
            $classes[$bucket] ??= ['class' => $bucket] + array_fill_keys(array_keys($totals), '0.0000');
            foreach (array_keys($totals) as $key) {
                $totals[$key] = Money::add($totals[$key], $row[$key]);
                $classes[$bucket][$key] = Money::add($classes[$bucket][$key], $row[$key]);
            }
        }
        ksort($classes);

        $balanced = Money::cmp($totals['open_debit'], $totals['open_credit']) === 0
            && Money::cmp($totals['move_debit'], $totals['move_credit']) === 0
            && Money::cmp($totals['close_debit'], $totals['close_credit']) === 0;

        return ['rows' => $rows, 'classes' => array_values($classes), 'totals' => $totals, 'balanced' => $balanced];
    }

    /**
     * One account's movements with a running balance, a page at a time.
     *
     * @return array{opening: string, closing: string, total: int, page: int, perPage: int, rows: list<array<string, mixed>>}
     */
    public function ledger(int $organizationId, int $entityId, int $accountId, string $from, string $to, int $page = 1, int $perPage = 100, ?string $expectedCurrency = null): array
    {
        InvalidLedgerRange::check($entityId, $accountId, $from, $to);
        $expected = $expectedCurrency ?? $this->expectedCurrency($organizationId, $entityId);
        $after = self::next($to);
        $openingRow = $this->ledgerOpening($organizationId, $entityId, $accountId, $from)->first();
        $opening = Money::sub(Money::of($openingRow->d ?? 0), Money::of($openingRow->c ?? 0));

        $ordered = $this->orderedLedger($organizationId, $entityId, $accountId, $from, $after);
        $total = (clone $ordered)->reorder()->count();
        $perPage = max(1, min(500, $perPage));
        $page = max(1, min($page, max(1, (int) ceil($total / $perPage))));
        $found = $ordered->forPage($page, $perPage)->get();

        $rows = [];
        foreach ($found as $row) {
            $rows[] = self::ledgerRow($row, $opening);
        }
        $closingRow = $this->lines($organizationId, $entityId)->where('l.ledger_account_id', $accountId)->where('e.transaction_date', '<', $after)
            ->selectRaw('COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c')->first();

        $this->checkLedgerCurrency($organizationId, $entityId, $accountId, $to, $expected);

        return [
            'opening' => $opening,
            'closing' => Money::sub(Money::of($closingRow->d ?? 0), Money::of($closingRow->c ?? 0)),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'rows' => $rows,
        ];
    }

    /**
     * Unpaginated, ordered rows for immediate CSV delivery. The opening sum and
     * all movements are read by the same SQL statement.
     *
     * @return LazyCollection<int, array{id: int, entry_id: int, date: string, journal: string, reference: string, description: string, debit: string, credit: string, balance: string}>
     */
    public function ledgerExportRows(int $organizationId, int $entityId, int $accountId, string $from, string $to): LazyCollection
    {
        InvalidLedgerRange::check($entityId, $accountId, $from, $to);
        $expected = $this->expectedCurrency($organizationId, $entityId);
        $this->checkLedgerCurrency($organizationId, $entityId, $accountId, $to, $expected);

        return $this->orderedLedger($organizationId, $entityId, $accountId, $from, self::next($to))
            ->crossJoinSub($this->ledgerOpening($organizationId, $entityId, $accountId, $from), 'opening_balance')
            ->select('w.*', 'opening_balance.d as opening_debit', 'opening_balance.c as opening_credit', 'opening_balance.min_currency', 'opening_balance.max_currency')
            ->cursor()
            ->map(function (stdClass $row) use ($expected, $entityId, $to, $accountId): array {
                $currencies = array_filter([$row->currency, $row->min_currency, $row->max_currency], is_string(...));
                $this->assertCurrency($currencies, $expected, $entityId, null, $to, $accountId);

                return self::ledgerRow($row, Money::sub(Money::of($row->opening_debit), Money::of($row->opening_credit)));
            });
    }

    private function ledgerOpening(int $organizationId, int $entityId, int $accountId, string $from): Builder
    {
        return $this->lines($organizationId, $entityId)->where('l.ledger_account_id', $accountId)->where('e.transaction_date', '<', $from)
            ->selectRaw('COALESCE(SUM(l.debit), 0) as d, COALESCE(SUM(l.credit), 0) as c, MIN(e.currency) as min_currency, MAX(e.currency) as max_currency');
    }

    private function orderedLedger(int $organizationId, int $entityId, int $accountId, string $from, string $after): Builder
    {
        $window = $this->lines($organizationId, $entityId)->where('l.ledger_account_id', $accountId)
            ->where('e.transaction_date', '>=', $from)->where('e.transaction_date', '<', $after)
            ->selectRaw('l.id as line_id, e.id as entry_id, e.transaction_date, e.journal_code, e.reference, e.description, e.currency, l.memo, l.debit, l.credit,'
                .' SUM(l.debit - l.credit) OVER (ORDER BY e.transaction_date, e.id, l.id) as running');

        return DB::query()->fromSub($window, 'w')->orderBy('w.transaction_date')->orderBy('w.entry_id')->orderBy('w.line_id');
    }

    /** @return array{id: int, entry_id: int, date: string, journal: string, reference: string, description: string, debit: string, credit: string, balance: string} */
    private static function ledgerRow(stdClass $row, string $opening): array
    {
        return [
            'id' => (int) $row->line_id,
            'entry_id' => (int) $row->entry_id,
            'date' => substr((string) $row->transaction_date, 0, 10),
            'journal' => $row->journal_code,
            'reference' => $row->reference,
            'description' => $row->memo !== null && $row->memo !== '' ? $row->memo : $row->description,
            'debit' => Money::of($row->debit),
            'credit' => Money::of($row->credit),
            'balance' => Money::add($opening, Money::of($row->running)),
        ];
    }

    /**
     * The four numbers on the overview, as of a date. Positive means the usual side.
     * The grouping follows the SYSCOHADA chart: class 5 cash, accounts 40 suppliers, 41 clients, classes 6 to 8 the result.
     *
     * @return array{cash: string, clients: string, suppliers: string, result: string}
     */
    public function headline(int $organizationId, int $entityId, string $asAt, string $yearStart, ?string $expectedCurrency = null): array
    {
        $sums = $this->sums($organizationId, $entityId, $yearStart, $asAt, $expectedCurrency);
        $accounts = LedgerAccount::query()->ofEntity($organizationId, $entityId)->get(['id', 'code', 'class', 'category']);
        $cash = $clients = $suppliers = $result = '0.0000';
        foreach ($accounts as $account) {
            $s = $sums[$account->id] ?? null;
            if ($s === null) {
                continue;
            }
            $net = Money::sub(Money::add($s['open_debit'], $s['move_debit']), Money::add($s['open_credit'], $s['move_credit']));
            $class = $account->class ?? (int) substr($account->code, 0, 1);
            if ($class === 5 && $account->category === 'asset') {
                $cash = Money::add($cash, $net);
            }
            if (str_starts_with($account->code, '41')) {
                $clients = Money::add($clients, $net);
            }
            if (str_starts_with($account->code, '40')) {
                $suppliers = Money::sub($suppliers, $net);
            }
            if ($class >= 6 && $class <= 8) {
                $result = Money::sub($result, Money::sub($s['move_debit'], $s['move_credit']));
            }
        }

        return ['cash' => $cash, 'clients' => $clients, 'suppliers' => $suppliers, 'result' => $result];
    }

    /**
     * Cash in and out per month over the last months, from the entries on cash accounts (class 5 assets).
     *
     * @return list<array{month: string, in: string, out: string}>
     */
    public function cashByMonth(int $organizationId, int $entityId, string $asAt, int $months = 6, ?string $expectedCurrency = null): array
    {
        $end = Carbon::parse($asAt)->startOfMonth();
        $first = $end->copy()->subMonthsNoOverflow($months - 1);
        $cashIds = LedgerAccount::query()->ofEntity($organizationId, $entityId)->where('category', 'asset')->where('class', 5)->pluck('id')->all();
        $result = [];
        for ($i = 0; $i < $months; $i++) {
            $result[$first->copy()->addMonthsNoOverflow($i)->format('Y-m')] = ['month' => $first->copy()->addMonthsNoOverflow($i)->format('Y-m'), 'in' => '0.0000', 'out' => '0.0000'];
        }
        if ($cashIds === []) {
            return array_values($result);
        }
        $expected = $expectedCurrency ?? $this->expectedCurrency($organizationId, $entityId);
        $rows = $this->lines($organizationId, $entityId)->whereIn('l.ledger_account_id', $cashIds)
            ->where('e.transaction_date', '>=', $first->toDateString())->where('e.transaction_date', '<', self::next(Carbon::parse($asAt)->toDateString()))
            ->groupByRaw('substr(CAST(e.transaction_date AS TEXT), 1, 7), e.currency')
            ->selectRaw('substr(CAST(e.transaction_date AS TEXT), 1, 7) as month, e.currency, SUM(l.debit) as money_in, SUM(l.credit) as money_out')
            ->get();
        $this->assertCurrency($rows->pluck('currency'), $expected, $entityId, $first->toDateString(), $asAt);

        foreach ($rows as $row) {
            if (isset($result[$row->month])) {
                $result[$row->month]['in'] = Money::of($row->money_in);
                $result[$row->month]['out'] = Money::of($row->money_out);
            }
        }

        return array_values($result);
    }
}

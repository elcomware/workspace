<?php

namespace Modules\Finance\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Recorded asset values for one entity. Totals describe the whole entity, even when
 * the visible register is searched or paged. No depreciation is calculated or posted.
 */
final class AssetsData
{
    private const array SORTS = [
        'tag' => 'tag', 'name' => 'name', 'acquired' => 'acquired_on',
        'life' => 'useful_months', 'cost' => 'cost',
    ];

    /** @return array<string, mixed> */
    public function forEntity(int $organizationId, int $entityId, Request $request, string $currency): array
    {
        $page = max(1, self::integer($request->input('page'), 1));
        $perPage = min(50, max(1, self::integer($request->input('per_page'), 25)));
        $rawSearch = $request->input('search');
        $search = is_string($rawSearch) ? mb_substr(trim($rawSearch), 0, 100) : '';
        $pattern = $search === '' ? '' : '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
        $askedSort = $request->input('sort');
        $sort = is_string($askedSort) && isset(self::SORTS[$askedSort]) ? $askedSort : 'acquired';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';

        if (DB::connection()->getDriverName() === 'pgsql') {
            // The only interpolated values are a hardcoded column and direction.
            // All totals, defects, counts, page bounds and page lines share one snapshot.
            $order = self::SORTS[$sort].' '.$dir;
            $statement = str_replace(['__ORDER__', '__FINAL_ORDER__'], [$order, 'p.'.$order], self::SNAPSHOT);
            $result = DB::select($statement, [$organizationId, $entityId, $currency, $pattern, $page, $perPage]);
            $summary = $result[0];
            if ((int) $summary->currency_defects > 0 || (int) $summary->depreciation_defects > 0) {
                return ['state' => 'unavailable', 'reason' => 'inconsistent_scope'];
            }
            $cost = Money::of((string) $summary->total_cost);
            $accumulated = Money::of((string) $summary->total_depreciated);
            $total = (int) $summary->filtered_count;
            $page = (int) $summary->page_number;
            $rows = [];
            foreach ($result as $asset) {
                if ($asset->id !== null) {
                    $rows[] = $this->row($asset, Money::of((string) $asset->depreciated));
                }
            }
        } else {
            // SQLite NUMERIC affinity may already have rounded stored REAL values.
            // Stream only scoped rows and use decimal strings for accumulation, never
            // a second floating point SUM. Exact production arithmetic uses PostgreSQL.
            $base = DB::table('fixed_assets as a')->where('a.organization_id', $organizationId)->where('a.legal_entity_id', $entityId);
            $cost = $accumulated = '0.0000';
            $assetCount = 0;
            foreach ((clone $base)->select(['a.cost', 'a.currency'])->cursor() as $asset) {
                if ($asset->currency !== $currency) {
                    return ['state' => 'unavailable', 'reason' => 'inconsistent_scope'];
                }
                $cost = Money::add($cost, Money::of($asset->cost));
                $assetCount++;
            }
            $depreciation = DB::table('depreciation_entries as d')
                ->join('fixed_assets as a', fn ($join) => $join->on('a.id', '=', 'd.asset_id')->on('a.organization_id', '=', 'd.organization_id'))
                ->join('journal_entries as e', fn ($join) => $join->on('e.id', '=', 'd.entry_id')->on('e.organization_id', '=', 'd.organization_id'))
                ->join('fiscal_periods as fp', fn ($join) => $join->on('fp.id', '=', 'd.period_id')->on('fp.organization_id', '=', 'd.organization_id'))
                ->where('a.organization_id', $organizationId)->where('a.legal_entity_id', $entityId);
            foreach ((clone $depreciation)->select(['d.amount', 'e.currency', 'e.legal_entity_id', 'e.status', 'e.period_id as journal_period', 'd.period_id', 'fp.legal_entity_id as period_entity'])->cursor() as $line) {
                if ($line->currency !== $currency || (int) $line->legal_entity_id !== $entityId || $line->status !== 'posted'
                    || (int) $line->journal_period !== (int) $line->period_id || (int) $line->period_entity !== $entityId) {
                    return ['state' => 'unavailable', 'reason' => 'inconsistent_scope'];
                }
                $accumulated = Money::add($accumulated, Money::of($line->amount));
            }
            $register = clone $base;
            if ($pattern !== '') {
                $register->where(function (Builder $query) use ($pattern): void {
                    $query->whereRaw("LOWER(a.tag) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("LOWER(a.name) LIKE ? ESCAPE '!'", [$pattern]);
                });
            }
            $total = $pattern === '' ? $assetCount : (clone $register)->count();
            $page = min($page, max(1, (int) ceil($total / $perPage)));
            $assets = $register->orderBy('a.'.self::SORTS[$sort], $dir)->orderBy('a.id')
                ->forPage($page, $perPage)->get(['a.id', 'a.tag', 'a.name', 'a.cost', 'a.acquired_on', 'a.useful_months', 'a.custodian_id']);
            $ids = $assets->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $depreciated = [];
            if ($ids !== []) {
                foreach ((clone $depreciation)->whereIn('d.asset_id', $ids)->select(['d.asset_id', 'd.amount'])->cursor() as $line) {
                    $id = (int) $line->asset_id;
                    $depreciated[$id] = Money::add($depreciated[$id] ?? '0.0000', Money::of($line->amount));
                }
            }
            $rows = [];
            foreach ($assets as $asset) {
                $rows[] = $this->row($asset, $depreciated[(int) $asset->id] ?? '0.0000');
            }
        }

        return [
            'state' => 'available',
            'assets' => $rows,
            'cost' => $cost,
            'depreciated' => $accumulated,
            'net' => Money::sub($cost, $accumulated),
            'serverState' => ['total' => $total, 'page' => $page, 'perPage' => $perPage,
                'sort' => ['key' => $sort, 'dir' => $dir], 'search' => $search],
        ];
    }

    private static function integer(mixed $value, int $default): int
    {
        $actual = filter_var($value, FILTER_VALIDATE_INT);

        return $actual === false ? $default : $actual;
    }

    /** @return array<string, mixed> */
    private function row(\stdClass $asset, string $done): array
    {
        $cost = Money::of($asset->cost);
        $months = (int) $asset->useful_months;

        return [
            'id' => (int) $asset->id, 'tag' => (string) $asset->tag, 'name' => (string) $asset->name,
            'cost' => $cost, 'acquiredOn' => substr((string) $asset->acquired_on, 0, 10), 'usefulMonths' => $months,
            'monthly' => $months > 0 ? bcdiv($cost, (string) $months, Money::SCALE) : '0.0000',
            'depreciated' => $done, 'net' => Money::sub($cost, $done),
            'custodianId' => $asset->custodian_id !== null ? (int) $asset->custodian_id : null,
        ];
    }

    private const string SNAPSHOT = <<<'SQL'
        WITH args AS (
            SELECT CAST(? AS bigint) AS organization_id, CAST(? AS bigint) AS entity_id, CAST(? AS text) AS currency,
                CAST(? AS text) AS pattern, CAST(? AS bigint) AS requested_page, CAST(? AS bigint) AS per_page
        ), scoped AS (
            SELECT a.id, a.organization_id, a.tag, a.name, a.cost, a.currency, a.acquired_on, a.useful_months, a.custodian_id
            FROM fixed_assets a JOIN args t ON a.organization_id = t.organization_id AND a.legal_entity_id = t.entity_id
        ), filtered AS (
            SELECT a.* FROM scoped a CROSS JOIN args t
            WHERE t.pattern = '' OR LOWER(a.tag) LIKE t.pattern ESCAPE '!' OR LOWER(a.name) LIKE t.pattern ESCAPE '!'
        ), totals AS (
            SELECT COALESCE(SUM(a.cost), 0) AS total_cost, COUNT(*) FILTER (WHERE a.currency <> t.currency) AS currency_defects
            FROM scoped a CROSS JOIN args t
        ), match_count AS (
            SELECT COUNT(*) AS filtered_count FROM filtered
        ), page_info AS (
            SELECT n.filtered_count,
                LEAST(t.requested_page, GREATEST(1, (n.filtered_count + t.per_page - 1) / t.per_page)) AS page_number
            FROM match_count n CROSS JOIN args t
        ), paged AS (
            SELECT * FROM filtered ORDER BY __ORDER__, id ASC
            LIMIT (SELECT per_page FROM args)
            OFFSET (SELECT (page_number - 1) * per_page FROM page_info CROSS JOIN args)
        ), scoped_depreciation AS (
            SELECT d.asset_id, d.amount,
                (e.currency <> t.currency OR e.legal_entity_id <> t.entity_id OR e.status <> 'posted'
                    OR e.period_id <> d.period_id OR fp.legal_entity_id <> t.entity_id) AS defect
            FROM scoped a
            JOIN depreciation_entries d ON d.organization_id = a.organization_id AND d.asset_id = a.id
            JOIN journal_entries e ON e.organization_id = d.organization_id AND e.id = d.entry_id
            JOIN fiscal_periods fp ON fp.organization_id = d.organization_id AND fp.id = d.period_id
            CROSS JOIN args t
        ), dep_totals AS (
            SELECT COALESCE(SUM(d.amount), 0) AS total_depreciated, COUNT(*) FILTER (WHERE d.defect) AS depreciation_defects
            FROM scoped_depreciation d
        ), page_dep AS (
            SELECT d.asset_id, SUM(d.amount) AS total
            FROM scoped_depreciation d JOIN paged p ON p.id = d.asset_id
            GROUP BY d.asset_id
        )
        SELECT x.filtered_count, x.page_number, c.total_cost::text AS total_cost, c.currency_defects,
            d.total_depreciated::text AS total_depreciated, d.depreciation_defects,
            p.id, p.tag, p.name, p.cost::text AS cost, p.acquired_on, p.useful_months, p.custodian_id,
            COALESCE(pd.total, 0)::text AS depreciated
        FROM page_info x CROSS JOIN totals c CROSS JOIN dep_totals d
        LEFT JOIN paged p ON TRUE LEFT JOIN page_dep pd ON pd.asset_id = p.id
        ORDER BY __FINAL_ORDER__, p.id ASC
        SQL;
}

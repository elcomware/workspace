<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pdo\Sqlite;

/** SQL paging over a tenant-scoped projection. Only declared columns are queryable. */
final class TableQuery
{
    /** Use contract-supplied labels without depending on another module's tables.
     * @param  literal-string  $column
     * @param  literal-string  $alias
     * @param  array<int,string>  $labels
     */
    public static function label(Builder $query, string $column, string $alias, array $labels, string $fallback): void
    {
        $expression = DB::getDriverName() === 'pgsql'
            ? "cast(? as jsonb) ->> cast($column as text)"
            : "json_extract(?, '$.\"' || $column || '\"')";

        $query->selectRaw("coalesce($expression, ?) as $alias", [json_encode((object) $labels, JSON_THROW_ON_ERROR), $fallback]);
    }

    /**
     * @param  list<literal-string>  $columns
     * @param  list<literal-string>  $filterable
     * @param  list<literal-string>  $extraSearch
     * @param  literal-string  $defaultOrder
     * @return array{ids:list<string>,state:array<string,mixed>,counts:array<string,int>}
     */
    public static function page(Builder $index, array $columns, array $filterable, string $defaultOrder, array $extraSearch = [], ?string $open = null, bool $batchFacets = false, bool $reuseFilteredPage = false, ?int $unfilteredTotal = null): array
    {
        $q = json_decode((string) request()->string('table'), true, 8);
        $size = max(1, min(500, (int) ($q['perPage'] ?? 10)));
        $key = $q['sort']['key'] ?? null;
        $position = array_search($key, $columns, true);
        $sort = $position !== false ? ['key' => $columns[$position], 'dir' => ($q['sort']['dir'] ?? null) === 'desc' ? 'desc' : 'asc'] : null;
        $search = is_string($q['search'] ?? null) ? $q['search'] : '';
        $base = DB::query()->fromSub($index, 'register_rows');
        $rows = clone $base;
        $filters = $facets = [];
        $grouped = $batchFacets && DB::getDriverName() === 'pgsql' && in_array($filterable, [['source', 'owner', 'stage'], ['stage', 'lead']], true)
            ? self::groupedFacetCounts($base, $filterable)
            : [];

        foreach ($filterable as $field) {
            $selected = $q['filters'][$field] ?? null;
            if (is_array($selected) && ($values = array_values(array_filter($selected, 'is_string')))) {
                $filters[$field] = $values;
                $rows->whereIn($field, $values);
            }
            $counts = $grouped[$field] ?? (clone $base)->select($field)
                ->selectRaw('count(*) as matches')->groupBy($field)->pluck('matches', $field)->all();
            ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
            // Equal natural/case-insensitive keys have no explicit SQL tie
            // ordering. Preserve the legacy single-field order in that case.
            if (isset($grouped[$field]) && self::hasFacetSortTie(array_keys($counts))) {
                $counts = (clone $base)->select($field)->selectRaw('count(*) as matches')->groupBy($field)->pluck('matches', $field)->all();
                ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
            }
            $facets[$field] = [];
            foreach ($counts as $value => $count) {
                $facets[$field][] = ['value' => (string) $value, 'count' => (int) $count];
            }
        }
        if (trim($search) !== '') {
            $text = 'cast(id as text)';
            foreach ([...$columns, ...$extraSearch] as $field) {
                $text .= " || ' ' || coalesce(cast($field as text), '')";
            }
            if (DB::getDriverName() === 'pgsql') {
                $text = "translate(lower($text), 'áàâäãåçéèêëíìîïñóòôöõúùûüýÿ', 'aaaaaaceeeeiiiinooooouuuuyy')";
            } else {
                $pdo = DB::connection()->getPdo();
                $fold = static fn (string $s): string => Str::lower(Str::ascii($s));
                if ($pdo instanceof Sqlite) {
                    $pdo->createFunction('table_fold', $fold, 1);
                } else {
                    $pdo->sqliteCreateFunction('table_fold', $fold, 1);
                }
                $text = "table_fold($text)";
            }
            $needle = strtr(Str::lower(Str::ascii(trim($search))), ['!' => '!!', '%' => '!%', '_' => '!_']);
            $rows->whereRaw("$text like ? escape '!'", ['%'.$needle.'%']);
        }
        $order = $defaultOrder;
        if ($sort) {
            $field = $sort['key'];
            $order = (in_array($field, ['at', 'follow'], true) ? $field : "lower($field)").' '.$sort['dir'].', '.$order;
        }
        if ($reuseFilteredPage && DB::getDriverName() === 'pgsql' && $open === null
            && $columns === ['name', 'about', 'source', 'owner', 'follow', 'stage']
            && $filterable === ['source', 'owner', 'stage']
            && $extraSearch === ['organisation']
            && $defaultOrder === 'is_lead desc, case when is_lead = 1 then created end desc, name, record_id desc') {
            [$ids, $counts, $total, $page] = self::filteredSalesPage($rows, $order, $size, max(1, (int) ($q['page'] ?? 1)));

            return ['ids' => $ids, 'counts' => $counts, 'state' => ['page' => $page, 'perPage' => $size, 'sort' => $sort, 'search' => $search, 'filters' => $filters ?: new \stdClass, 'facets' => $facets, 'total' => $total]];
        }
        // A caller may already have counted this exact outer input. Never
        // use that count when table search or facet filters narrow its rows.
        $total = $unfilteredTotal !== null && $filters === [] && trim($search) === ''
            ? $unfilteredTotal
            : $rows->count();
        $page = max(1, min((int) ceil($total / $size), (int) ($q['page'] ?? 1)));
        if ($open !== null && ctype_digit($open)) {
            $ranked = (clone $rows)->select('id')->selectRaw("row_number() over (order by $order) as position_in_queue");
            $position = DB::query()->fromSub($ranked, 'ranked')->where('id', $open)->value('position_in_queue');
            if ($position !== null) {
                $page = 1 + intdiv((int) $position - 1, $size);
            }
        }
        $counts = $ids = [];
        $withCounts = in_array('follow', $columns, true);
        foreach ($rows->orderByRaw($order)->forPage($page, $size)->get($withCounts ? ['id', 'follow'] : ['id']) as $row) {
            $ids[] = (string) $row->id;
            if ($withCounts) {
                $counts[$row->id] = (int) $row->follow;
            }
        }

        return ['ids' => $ids, 'counts' => $counts, 'state' => ['page' => $page, 'perPage' => $size, 'sort' => $sort, 'search' => $search, 'filters' => $filters ?: new \stdClass, 'facets' => $facets, 'total' => $total]];
    }

    /** @return array{list<string>, array<string, int>, int, int} */
    private static function filteredSalesPage(Builder $rows, string $order, int $size, int $requestedPage): array
    {
        // The caller pins the Sales projection and allowlists sort columns.
        // Only this statement shares the filtered rank; facets still use the
        // unfiltered register, and no result is kept between requests.
        $columns = ['id', 'follow', 'is_lead', 'created', 'name', 'record_id', 'about', 'source', 'owner', 'stage'];
        $projection = (clone $rows)->select($columns);
        $filtered = $projection->toSql();
        $sql = <<<SQL
            with filtered as materialized ($filtered),
            tally as (select count(*) as total from filtered),
            bounds as (
                select total,
                    greatest(1::bigint, least(cast(? as bigint),
                        (total + cast(? as bigint) - 1) / cast(? as bigint))) as page
                from tally
            )
            select total, page, (
                select coalesce(
                    json_agg(json_build_object('id', id, 'follow', follow) order by $order),
                    '[]'::json
                )
                from (
                    select id, follow, is_lead, created, name, record_id, about, source, owner, stage
                    from filtered
                    order by $order
                    limit cast(? as bigint)
                    offset (select (page - 1) * cast(? as bigint) from bounds)
                ) as picked
            ) as items
            from bounds
            SQL;
        $result = $projection->getConnection()->selectOne(
            $sql,
            [...$projection->getBindings(), $requestedPage, $size, $size, $size, $size],
            ! $projection->useWritePdo,
        );
        if (! $result instanceof \stdClass) {
            throw new \LogicException('The filtered Sales register did not return a count.');
        }

        /** @var list<array{id: string, follow: int}> $items */
        $items = json_decode((string) $result->items, true, flags: JSON_THROW_ON_ERROR);
        $ids = $counts = [];
        foreach ($items as $item) {
            $ids[] = $item['id'];
            $counts[$item['id']] = $item['follow'];
        }

        return [$ids, $counts, (int) $result->total, (int) $result->page];
    }

    /** @param list<int|string> $keys */
    private static function hasFacetSortTie(array $keys): bool
    {
        for ($i = 1; $i < count($keys); $i++) {
            if (strnatcasecmp((string) $keys[$i - 1], (string) $keys[$i]) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * One PostgreSQL pass over the unfiltered register for opted-in facet sets.
     *
     * @param  list<literal-string>  $fields
     * @return array<string, array<int|string, int>>
     */
    private static function groupedFacetCounts(Builder $base, array $fields): array
    {
        // Both shapes are opt-in and fixed. Do not interpolate a field from
        // the user or a future caller into the grouped SQL.
        $portfolio = $fields === ['stage', 'lead'];
        $counts = $portfolio ? ['stage' => [], 'lead' => []] : ['source' => [], 'owner' => [], 'stage' => []];
        $byMask = $portfolio ? [1 => 'stage', 2 => 'lead'] : [3 => 'source', 5 => 'owner', 6 => 'stage'];
        $rows = (clone $base)->select($fields)
            ->selectRaw('count(*) as matches')
            ->selectRaw($portfolio ? 'grouping(stage, lead) as facet_mask' : 'grouping(source, owner, stage) as facet_mask')
            ->groupByRaw($portfolio ? 'grouping sets ((stage), (lead))' : 'grouping sets ((source), (owner), (stage))')
            ->get();
        foreach ($rows as $row) {
            $field = $byMask[(int) $row->facet_mask];
            // Match the existing pluck key coercion, including a genuine NULL.
            $counts[$field][(string) $row->{$field}] = (int) $row->matches;
        }

        return $counts;
    }
}

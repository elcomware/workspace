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
    public static function page(Builder $index, array $columns, array $filterable, string $defaultOrder, array $extraSearch = [], ?string $open = null): array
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
        foreach ($filterable as $field) {
            $selected = $q['filters'][$field] ?? null;
            if (is_array($selected) && ($values = array_values(array_filter($selected, 'is_string')))) {
                $filters[$field] = $values;
                $rows->whereIn($field, $values);
            }
            $counts = (clone $base)->select($field)->selectRaw('count(*) as matches')->groupBy($field)->pluck('matches', $field)->all();
            ksort($counts, SORT_NATURAL | SORT_FLAG_CASE);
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
        $total = $rows->count();
        $order = $defaultOrder;
        if ($sort) {
            $field = $sort['key'];
            $order = (in_array($field, ['at', 'follow'], true) ? $field : "lower($field)").' '.$sort['dir'].', '.$order;
        }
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
}

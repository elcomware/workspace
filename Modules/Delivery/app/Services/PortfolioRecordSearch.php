<?php

namespace Modules\Delivery\Services;

use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Pdo\Sqlite;
use stdClass;

final class PortfolioRecordSearch
{
    private const LIMIT = 25;

    /** @return array{items:list<array{label:string,code:string,kind:string,title:string,href:string}>,more:bool} */
    public function find(Organization $organization, string $term): array
    {
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $fold = static fn (string $value): string => Str::lower(Str::ascii($value));
            if ($pdo instanceof Sqlite) {
                $pdo->createFunction('delivery_finder_fold', $fold, 1);
            } else {
                $pdo->sqliteCreateFunction('delivery_finder_fold', $fold, 1);
            }
        } elseif ($driver !== 'pgsql') {
            throw new LogicException('Unsupported Delivery finder database.');
        }

        $base = DB::table('projects as p')->where('p.organization_id', $organization->id);
        $task = (clone $base)->join('tasks as item', $this->joinProject(...))
            ->selectRaw("p.id as project_id, p.code, item.id, item.title, 'Task' as kind");
        $record = (clone $base)->join('delivery_records as item', 'item.project_id', '=', 'p.id')->where('item.kind', '!=', 'Process')
            ->selectRaw('p.id as project_id, p.code, item.id, item.title, item.kind');
        $phase = (clone $base)->join('project_phases as item', $this->joinProject(...))
            ->selectRaw("p.id as project_id, p.code, item.id, item.name as title, 'Gate' as kind");

        $gate = (clone $base)->join('project_phases as item', $this->joinProject(...))
            ->join('phase_gates as g', static fn (JoinClause $join) => $join->on('g.organization_id', 'item.organization_id')->on('g.project_id', 'item.project_id')->on('g.phase_id', 'item.id'))
            ->where('g.revision', '=', DB::table('phase_gates as latest')
                ->whereColumn('latest.organization_id', 'g.organization_id')->whereColumn('latest.project_id', 'g.project_id')
                ->whereColumn('latest.phase_id', 'g.phase_id')->selectRaw('max(latest.revision)'));
        if ($driver === 'pgsql') {
            // Join expression and result ordinality are fixed SQL; never build them from inputs.
            $gate->crossJoin(DB::raw("lateral json_array_elements(case when json_typeof(g.items) = 'array' then g.items else '[]'::json end) with ordinality as entry(value, ordinal)"))
                ->selectRaw("p.id as project_id, p.code, item.id, entry.ordinal, 'Deliverable' as kind, case when json_typeof(entry.value->'title')='string' then entry.value->>'title' end as title");
        } else {
            $gate->crossJoin(DB::raw("json_each(case when json_valid(g.items) then case when json_type(g.items)='array' then g.items else '[]' end else '[]' end) as entry"))
                ->selectRaw("p.id as project_id, p.code, item.id, cast(entry.key as integer)+1 as ordinal, 'Deliverable' as kind, case when entry.type='object' then case when json_type(entry.value,'$.title')='text' then json_extract(entry.value,'$.title') end end as title");
        }

        $items = [];
        foreach (['task' => $task, 'record' => $record, 'phase' => $phase, 'gate' => $gate] as $type => $query) {
            $rows = $this->matching($query, $driver, $term);
            if ($type === 'gate') {
                $rows->orderBy('ordinal');
            }
            foreach ($rows->limit(self::LIMIT + 1)->get() as $row) {
                $items[] = $this->item($organization, $row, match ($type) {
                    'task' => ['tab' => 'work', 'layout' => 'list', 'task' => (string) $row->id],
                    'record' => ['tab' => 'registers', 'kind' => (string) $row->kind, 'record' => (string) $row->id],
                    'phase' => ['tab' => 'gates', 'phase' => (string) $row->id],
                    'gate' => ['tab' => 'gates', 'phase' => (string) $row->id, 'deliverable' => (string) $row->ordinal],
                });
            }
            if (count($items) > self::LIMIT) {
                break;
            }
        }

        if (count($items) <= self::LIMIT) {
            // Small static registry, not a query on or hydration of all project rows.
            $catalog = null;
            foreach (RegisterData::processes() as $key => $row) {
                $choice = DB::query()->selectRaw('cast(? as text) as id, cast(? as text) as kind, cast(? as text) as title', [(string) $key, 'Process '.$key, $row[4]]);
                $catalog = $catalog === null ? $choice : $catalog->unionAll($choice);
            }
            if ($catalog !== null) {
                $process = (clone $base)->crossJoinSub($catalog, 'item')->selectRaw('p.id as project_id, p.code, item.id, item.title, item.kind');
                foreach ($this->matching($process, $driver, $term)->limit(self::LIMIT + 1)->get() as $row) {
                    $items[] = $this->item($organization, $row, ['tab' => 'matrix', 'process' => (string) $row->id]);
                }
            }
        }

        return ['items' => array_slice($items, 0, self::LIMIT), 'more' => count($items) > self::LIMIT];
    }

    private function joinProject(JoinClause $join): void
    {
        $join->on('item.project_id', 'p.id')->on('item.organization_id', 'p.organization_id');
    }

    private function pattern(string $value): string
    {
        return '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    private function matching(Builder $source, string $driver, string $term): Builder
    {
        // Search both canonical and translated display labels. The SQL skeleton
        // is fixed and every translation or user-provided term is a binding.
        $keys = ['Task', 'Gate', 'Deliverable', 'Risk', 'Issue', 'Assumption', 'Constraint', 'Decision', 'Change', 'Stakeholder', 'Lesson', 'Quality', 'RACI', 'Communication', 'Procurement', 'Report'];
        $bindings = [];
        $cases = [];
        foreach ($keys as $key) {
            $cases[] = 'when kind = ? then ?';
            array_push($bindings, $key, __($key));
        }
        $cases[] = "when kind like 'Process %' then ? || substr(kind, 8)";
        $bindings[] = __('Process');
        $localized = 'case '.implode(' ', $cases).' else kind end';
        $labels = DB::query()->fromSub($source, 'record_choices')->select('*')
            ->selectRaw("code || ' · ' || kind || ' · ' || title as canonical_label")
            ->selectRaw("code || ' · ' || ($localized) || ' · ' || title as localized_label", $bindings);

        $original = $this->pattern($term);
        $lower = $this->pattern(Str::lower($term));
        $ascii = trim(Str::lower(Str::ascii($term)));

        return DB::query()->fromSub($labels, 'search_labels')->whereNotNull('title')
            ->where(function (Builder $query) use ($driver, $original, $lower, $ascii): void {
                foreach (['canonical_label', 'localized_label'] as $column) {
                    foreach ([$column, "replace($column, ' · ', ' ')"] as $text) {
                        // Original Unicode is always searchable, even if the
                        // optional accents/transliteration pass cannot fold it.
                        $query->orWhereRaw("$text like ? escape '!'", [$original])
                            ->orWhereRaw("lower($text) like ? escape '!'", [$lower]);
                        if ($ascii !== '') {
                            $folded = $driver === 'pgsql'
                                ? "translate(lower($text), 'áàâäãåçéèêëíìîïñóòôöõúùûüýÿ', 'aaaaaaceeeeiiiinooooouuuuyy')"
                                : "delivery_finder_fold($text)";
                            $query->orWhereRaw("$folded like ? escape '!'", [$this->pattern($ascii)]);
                        }
                    }
                }
            })
            ->orderBy('code')->orderBy('project_id')->orderBy('id');
    }

    /** @param array<string,string> $parameters
     * @return array{label:string,code:string,kind:string,title:string,href:string}
     */
    private function item(Organization $organization, stdClass $row, array $parameters): array
    {
        return [
            'label' => $row->code.' · '.$row->kind.' · '.$row->title,
            'code' => (string) $row->code,
            'kind' => (string) $row->kind,
            'title' => (string) $row->title,
            'href' => '/work/'.rawurlencode($organization->slug).'/delivery?'.http_build_query(['project' => $row->project_id] + $parameters, '', '&', PHP_QUERY_RFC3986),
        ];
    }
}

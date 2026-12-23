<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use Modules\Strategy\Models\Indicator;

final class IndicatorSourceChoices
{
    public function __construct(private readonly ContributionScope $scopes) {}

    /** @return array{items:list<array{id:int,label:string,detail:string}>,page:int,more:bool} */
    public function read(Indicator $indicator, string $source, string $reducer, string $start, string $end, string $search, int $page): array
    {
        abort_unless(in_array($reducer, IndicatorSourceCompatibility::options($indicator)[$source] ?? [], true), 422);
        $org = $indicator->organization_id;
        if ($source === 'key_result') {
            $rows = DB::table('key_results')->where('organization_id', $org)->where('objective_id', $indicator->objective_id)
                ->where('unit', $indicator->unit)->where('direction', $indicator->direction)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('indicator_source_periods as p')
                    ->whereColumn('p.organization_id', 'key_results.organization_id')->whereColumn('p.key_result_id', 'key_results.id')
                    ->whereDate('p.period_start', '<=', $end)->whereDate('p.period_end', '>=', $start))
                ->when(trim($search) !== '', fn ($q) => $q->whereRaw('lower(title) like ?', ['%'.mb_strtolower(trim($search)).'%']))
                ->orderBy('title')->orderBy('id')->offset(($page - 1) * 25)->limit(26)->get(['id', 'title']);
            $items = $rows->take(25)->map(static fn ($r): array => ['id' => (int) $r->id, 'label' => (string) $r->title, 'detail' => ''])->values()->all();

            return ['items' => array_values($items), 'page' => $page, 'more' => $rows->count() > 25];
        }

        $rows = DB::table('contribution_definitions as d')
            ->join('strategic_contributions as c', fn ($j) => $j->on('d.organization_id', 'c.organization_id')->on('d.contribution_id', 'c.id'))
            ->where('d.organization_id', $org)->where('c.objective_id', $indicator->objective_id)->where('c.indicator_id', $indicator->id)
            ->where('c.relationship', 'candidate_result')->where('d.status', 'validated')->where('d.unit', $indicator->unit)
            ->where('d.direction', $indicator->direction)->where('d.measurement_kind', $reducer === 'ratio' ? 'ratio' : 'scalar')
            ->whereDate('d.starts', '<=', $start)->whereDate('d.ends', '>=', $end)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contribution_checkins as e')->whereColumn('e.organization_id', 'd.organization_id')
                ->whereColumn('e.contribution_id', 'd.contribution_id')->whereDate('e.period_start', '<=', $end)->whereDate('e.period_end', '>=', $start)
                ->where(fn ($q) => $q->whereDate('e.period_start', '<>', $start)->orWhereDate('e.period_end', '<>', $end)->orWhereColumn('e.definition_id', '<>', 'd.id')))
            ->where(fn ($q) => $q->whereExists(fn ($e) => $e->selectRaw('1')->from('contribution_checkins as e')->whereColumn('e.organization_id', 'd.organization_id')
                ->whereColumn('e.contribution_id', 'd.contribution_id')->whereColumn('e.definition_id', 'd.id')->whereDate('e.period_start', $start)->whereDate('e.period_end', $end))
                ->orWhereNotExists(fn ($n) => $n->selectRaw('1')->from('contribution_definitions as n')->whereColumn('n.organization_id', 'd.organization_id')->whereColumn('n.contribution_id', 'd.contribution_id')
                    ->where('n.status', 'validated')->whereColumn('n.revision', '>', 'd.revision')->whereDate('n.starts', '<=', $start)->whereDate('n.ends', '>=', $end)))
            ->when(trim($search) !== '', fn ($q) => $q->whereRaw('lower(d.title) like ?', ['%'.mb_strtolower(trim($search)).'%']))
            ->orderBy('d.title')->orderBy('d.id')->offset(($page - 1) * 25)->limit(26)
            ->get(['d.id', 'd.title', 'd.revision', 'c.scope', 'c.unit_id', 'c.team_id', 'c.employee_id']);
        $facts = $this->scopes->facts($org, now()->toDateString());
        $items = $rows->take(25)->map(static function ($row) use ($facts): array {
            $subject = match ($row->scope) {
                'unit' => $facts['structure']->units[$row->unit_id]->name ?? '',
                'team' => $facts['structure']->teams[$row->team_id]->name ?? '',
                'employee' => $facts['staff'][$row->employee_id]->name ?? '',
                default => __('Organization'),
            };

            return ['id' => (int) $row->id, 'label' => (string) $row->title, 'detail' => $subject.' · '.__('Version').' '.$row->revision];
        })->values()->all();

        return ['items' => array_values($items), 'page' => $page, 'more' => $rows->count() > 25];
    }
}

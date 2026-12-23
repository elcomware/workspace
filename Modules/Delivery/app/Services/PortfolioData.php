<?php

namespace Modules\Delivery\Services;

use App\Contracts\Finance\ProjectExpenses;
use App\Contracts\Media\MediaSpaces;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

final class PortfolioData
{
    /**
     * @param  list<string>|null  $ids
     * @param  Collection<int,Project>|null  $pageProjects
     * @return array<string,mixed>
     */
    public function forOrganization(Organization $org, ?int $selected, ?array $ids = null, bool $showJournal = false, bool $includeOutsidePage = true, ?Collection $pageProjects = null, bool $includeRecordLinks = true, bool $includeTemplates = true): array
    {
        $projects = $this->matchingPageGraph($org, $selected, $ids, $pageProjects)
            ?? Project::where('organization_id', $org->id)->when($ids !== null, fn ($q) => $q->whereKey($ids))->with(['phases', 'baselines', 'tasks'])->get();
        $otherProjects = $ids === null || ! $includeOutsidePage ? [] : $this->outsidePage($org->id, $ids);
        $pageScoped = $ids !== null;
        $ids = array_values($projects->map(static fn (Project $project): int => $project->id)->all());
        $directory = ! $includeRecordLinks ? collect() : DB::table('delivery_records')->whereIn('project_id', $ids)->where('kind', '!=', 'Process')->orderBy('title')->get(['project_id', 'id', 'title', 'kind'])->groupBy('project_id');
        $records = DB::table('delivery_records')->whereIn('project_id', $ids)->whereIn('kind', ['Risk', 'Change'])->whereNotIn('status', ['Closed', 'Done', 'Rejected', 'Approved'])->get()->groupBy('project_id');
        $gates = DB::table('phase_gates')->whereIn('project_id', $ids)->orderByDesc('revision')->get()->unique('phase_id')->keyBy('phase_id');
        $approved = $pageScoped && $ids === [] ? collect() : DB::table('change_requests')->where('organization_id', $org->id)->where('decision', 'Approved')->when($pageScoped, fn ($query) => $query->whereIntegerInRaw('project_id', $ids))->groupBy('project_id')->selectRaw('project_id,sum(cost_delta) as delta,sum(days_delta) as days')->get()->keyBy('project_id');
        $costs = [];
        $time = DB::table('time_entries as t')
            ->join('tasks as j', 't.task_id', '=', 'j.id')
            ->leftJoin('project_charters as c', static fn ($join) => $join
                ->on('c.organization_id', '=', 't.organization_id')
                ->on('c.project_id', '=', 'j.project_id'))
            ->where('t.organization_id', $org->id)->whereIn('j.project_id', $ids)
            ->select('j.project_id', 't.worked_on', 'j.phase_id', 'j.id', 'j.title', 't.minutes', 'c.hourly_rate');
        foreach ($time->get() as $row) {
            $costs[$row->project_id][] = [$row->worked_on, 'time', $row->minutes / 60 * ($row->hourly_rate ?? 0), $row->title.' · '.$row->minutes.' min', $row->phase_id, $row->id];
        }
        foreach (DB::table('project_delivery_logs')->where('organization_id', $org->id)->whereIn('project_id', $ids)->get() as $row) {
            $costs[$row->project_id][] = [$row->logged_on, 'logs', (float) $row->cost, $row->title, null, null];
        }
        if ((! $pageScoped || $ids !== []) && app()->bound(ProjectExpenses::class)) {
            $reader = app(ProjectExpenses::class);
            $detail = $showJournal ? $selected : null;
            $expenses = $pageScoped ? $reader->dailyForProjects($org->id, $ids, $detail) : $reader->daily($org->id, $detail);
            foreach ($expenses as $entry) {
                $costs[$entry->project_id][] = [$entry->day, 'finance', (float) $entry->amount, $entry->title ?? 'Posted purchases', null, null];
            }
        }
        $stats = [];
        foreach ($projects as $p) {
            $base = $p->baselines->first();
            $adjustment = $approved->get($p->id);
            $budget = (float) ($base->budget ?? 0) + (float) ($adjustment->delta ?? 0);
            $start = $p->starts->copy()->startOfDay();
            $end = $base?->target_finish->copy()->addDays((int) ($adjustment->days ?? 0)) ?? $p->ends ?? $start;
            $duration = max(1, (int) $start->diffInDays($end));
            $points = max(1, $p->tasks->sum(fn ($task) => max(1, $task->points)));
            $series = [];
            $today = today();
            $days = $p->id === $selected ? range(0, 8) : [8];
            foreach ($days as $i) {
                $day = $today->copy()->subDays((8 - $i) * max(1, (int) ceil($start->diffInDays($today) / 8)));
                $iso = $day->toDateString();
                $done = $p->tasks->filter(fn ($t) => $t->done_at && $t->done_at->toDateString() <= $iso)->sum(fn ($task) => max(1, $task->points));
                $pv = $budget * min(1, max(0, $start->diffInDays($day, false) / $duration));
                $ev = $budget * $done / $points;
                $actual = ['finance' => 0, 'logs' => 0, 'time' => 0];
                foreach ($costs[$p->id] ?? [] as [$date,$source,$amount]) {
                    if ($date <= $iso) {
                        $actual[$source] += $amount;
                    }
                }
                $ac = array_sum($actual);
                $series[] = compact('iso', 'pv', 'ev', 'ac', 'done', 'points');
            }
            $phases = [];
            foreach ($p->phases as $phase) {
                $gate = $gates->get($phase->id);
                $phases[] = ['id' => $phase->id, 'name' => $phase->name, 'start' => $phase->starts->toDateString(), 'end' => $phase->ends?->toDateString(), 'decision' => $gate->decision ?? null,
                    'awaiting' => $gate && $gate->shared && $gate->approval && ! $gate->response,
                    'items' => $gate ? array_column(GateItems::read($gate->items, $gate->id), 'title') : [], 'allocations' => json_decode($phase->getAttribute('allocations') ?? '{}')];
            }
            $entries = [];
            if ($selected === $p->id) {
                foreach ($costs[$p->id] ?? [] as [$date,$source,$amount,$title,$phaseId,$taskId]) {
                    if ($date > $iso || ! $amount) {
                        continue;
                    }
                    if (! $phaseId) {
                        foreach ($phases as $candidate) {
                            if ($date >= $candidate['start'] && (! $candidate['end'] || $candidate['end'] >= $date)) {
                                $phaseId = $candidate['id'];
                                break;
                            }
                        }
                    }
                    $entries[] = compact('date', 'source', 'amount', 'title', 'phaseId', 'taskId');
                }
            }
            $links = $directory->get($p->id, []);
            $topRisk = null;
            $risk = 0;
            $changes = 0;
            foreach ($records->get($p->id, []) as $r) {
                if ($r->kind === 'Change') {
                    $changes++;

                    continue;
                }
                $data = json_decode($r->data);
                $score = (int) ($data->probability ?? 0) * (int) ($data->impact ?? 0);
                if ($topRisk === null || $score > $risk) {
                    $risk = $score;
                    $topRisk = ['id' => $r->id, 'title' => $r->title];
                }
            }
            $stats[$p->id] = EarnedValue::metrics($budget, $pv, $ev, $ac) + compact('entries', 'series', 'actual', 'phases', 'risk', 'changes', 'topRisk', 'links') + ['currency' => $p->currency];
        }
        $space = null;
        if ($selected) {
            foreach (app(MediaSpaces::class)->listForOrganization($org->id) as $s) {
                if ($s->scopeType === 'project' && $s->scopeId === $selected) {
                    $space = $s->id;
                }
            }
        }

        return ['otherProjects' => $otherProjects, 'processNames' => array_column(RegisterData::processes(), 4, 0), 'performance' => $stats, 'space' => $space, 'templates' => ! $includeTemplates ? [] : DB::table('delivery_templates')->where('organization_id', $org->id)->get(['id', 'name'])];
    }

    /**
     * @param  list<string>|null  $ids
     * @param  Collection<int,Project>|null  $graph
     * @return Collection<int,Project>|null
     */
    private function matchingPageGraph(Organization $org, ?int $selected, ?array $ids, ?Collection $graph): ?Collection
    {
        if ($selected !== null || $ids === null || $graph === null || count($ids) !== $graph->count()) {
            return null;
        }
        $keys = array_fill_keys(array_map(static fn (string $id): string => 'p:'.$id, $ids), true);
        foreach ($graph as $project) {
            if ($project->organization_id !== $org->id || ! isset($keys['p:'.$project->id])
                || ! $project->relationLoaded('tasks') || ! $project->relationLoaded('baselines')) {
                return null;
            }
            unset($keys['p:'.$project->id]);
        }

        return $keys === [] ? $graph->loadMissing('phases') : null;
    }

    /**
     * The finder can open records from other pages without fetching each project's workspace.
     *
     * @param  list<string>  $visible
     * @return list<array<string, mixed>>
     */
    private function outsidePage(int $organization, array $visible): array
    {
        $projects = DB::table('projects')->where('organization_id', $organization)
            ->whereNotIn('id', $visible)->orderBy('code')->get(['id', 'code']);
        if ($projects->isEmpty()) {
            return [];
        }

        $ids = $projects->pluck('id');
        $tasks = DB::table('tasks')->whereIn('project_id', $ids)->get(['project_id', 'id', 'title'])->groupBy('project_id');
        $links = DB::table('delivery_records')->whereIn('project_id', $ids)->where('kind', '!=', 'Process')
            ->get(['project_id', 'id', 'title', 'kind'])->groupBy('project_id');
        $gates = DB::table('phase_gates')->whereIn('project_id', $ids)->orderByDesc('revision')
            ->get(['id', 'phase_id', 'items'])->unique('phase_id')->keyBy('phase_id');
        $phases = [];
        foreach (DB::table('project_phases')->whereIn('project_id', $ids)->get(['project_id', 'id', 'name']) as $phase) {
            $gate = $gates->get($phase->id);
            $phases[$phase->project_id][] = [
                'id' => $phase->id, 'name' => $phase->name,
                'items' => $gate ? array_column(GateItems::read($gate->items, $gate->id), 'title') : [],
            ];
        }

        $index = [];
        foreach ($projects as $project) {
            $index[] = [
                'id' => (string) $project->id, 'code' => $project->code,
                'tasks' => $tasks->get($project->id, []),
                'links' => $links->get($project->id, []),
                'phases' => $phases[$project->id] ?? [],
            ];
        }

        return $index;
    }
}

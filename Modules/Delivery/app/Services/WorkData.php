<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;

final class WorkData
{
    /** @return array<string,mixed> */
    public function forProject(Project $project): array
    {
        $tasks = $project->tasks()->with('dependencies')->withSum('timeEntries', 'minutes')->get();
        $project->setRelation('tasks', $tasks);
        $anchor = $project->starts->copy()->startOfDay();
        $jobs = $edges = $rows = [];
        foreach ($tasks as $task) {
            $end = $task->ends ?? $task->starts ?? $anchor;
            $start = $task->starts ?? $end;
            $jobs[$task->id] = ['fixed' => $task->done_at !== null || (bool) ($task->work_details['fixed'] ?? false), 'start' => (int) $anchor->diffInDays($start, false), 'duration' => max(1, 1 + (int) $start->diffInDays($end, false))];
            $links = [];
            foreach ($task->dependencies as $dependency) {
                $links[] = $edges[] = ['from' => $dependency->predecessor_id, 'to' => $task->id, 'type' => $dependency->dependency_type, 'lag' => $dependency->lag_days];
            }
            $rows[$task->id] = [
                'start' => $start->toDateString(), 'end' => $end->toDateString(), 'phase' => $task->phase_id, 'links' => $links,
                'minutes' => (int) $task->getAttribute('time_entries_sum_minutes'), 'done' => $task->done_at?->toDateString(),
                ...($task->work_details ?? []),
            ];
        }
        $schedule = (new CriticalPath)->schedule($jobs, $edges);
        $preview = request()->filled('moveTask') ? app(MovePreview::class)->calculate($project, $anchor, $jobs, $edges, $schedule, request()->integer('moveTask'), request()->integer('moveDays')) : null;
        foreach ($schedule as $id => $plan) {
            $rows[$id] += ['forecastStart' => $anchor->copy()->addDays($plan['start'])->toDateString(), 'forecastEnd' => $anchor->copy()->addDays($plan['end'])->toDateString(), 'slack' => $plan['float']];
        }
        $sprints = [];
        foreach ($project->sprints as $sprint) {
            $sprints[ResolveSprint::nameOf($sprint)] = ['id' => $sprint->id] + ($sprint->work_details ?? []);
        }

        $page = null;
        if (request()->input('tab') === 'work' && request()->input('layout', 'list') === 'list') {
            $page = app(TaskPage::class)->forProject($project);
            $rows = array_intersect_key($rows, array_flip([...$page['ids'], request()->integer('task')]));
        }
        $calendar = [];
        foreach ($project->phases as $phase) {
            $calendar[] = ['id' => $phase->id, 'name' => $phase->name, 'gate' => $phase->ends?->toDateString()];
        }
        $charter = DB::table('project_charters')->where('project_id', $project->id)->first();
        $weekly = $charter ? floor(5 * $charter->daily_hours / $charter->hours_per_point) : null;

        return ['preview' => $preview, 'page' => $page, 'weekly' => $weekly, 'calendar' => $calendar, 'rows' => $rows, 'space' => DeliveryMediaSpaces::definitionFor($project)->key, 'phases' => $project->phases()->pluck('name', 'id'), 'limits' => $project->columns()->pluck('wip_limit', 'id'), 'sprints' => $sprints];
    }
}

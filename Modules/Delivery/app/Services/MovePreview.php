<?php

namespace Modules\Delivery\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Crypt;
use Modules\Delivery\Models\Project;

final class MovePreview
{
    /** @param array<int,array{start:int,duration:int,fixed:bool}> $jobs
     * @param  list<array{from:int,to:int,type:string,lag:int}>  $edges
     * @param  array<int,array{start:int,end:int,float:int}>  $plan
     * @return array<string,mixed>
     */
    public function calculate(Project $project, CarbonInterface $anchor, array $jobs, array $edges, array $plan, int $task, int $days): array
    {
        if (! $days || ! isset($jobs[$task]) || $jobs[$task]['fixed'] || abs($days) > 3660) {
            return ['error' => 'Select a movable task and a shift of up to ten years.'];
        }
        $jobs[$task]['start'] = $plan[$task]['start'] + $days;
        $next = (new CriticalPath)->schedule($jobs, $edges);
        if ($next[$task]['start'] !== $jobs[$task]['start']) {
            return ['error' => 'This move would violate a predecessor constraint.'];
        }
        $changes = [];
        foreach ($next as $id => $dates) {
            if ($dates['start'] === $plan[$id]['start']) {
                continue;
            }
            if ($jobs[$id]['fixed']) {
                return ['error' => 'A fixed or completed successor prevents this move.'];
            }
            $changes[$id] = [$anchor->copy()->addDays($dates['start'])->toDateString(), $anchor->copy()->addDays($dates['end'])->toDateString()];
        }
        $token = Crypt::encryptString(json_encode(['project' => $project->id, 'expires' => now()->addMinutes(20)->timestamp, 'changes' => $changes, 'snapshot' => $this->snapshot($project)], JSON_THROW_ON_ERROR));

        return ['changes' => $changes, 'token' => $token];
    }

    /** @return array<int,array{?string,?string,bool,bool,string}> */
    public function snapshot(Project $project): array
    {
        $state = [];
        foreach ($project->tasks as $task) {
            $state[$task->id] = [$task->starts?->toDateString(), $task->ends?->toDateString(), (bool) ($task->work_details['fixed'] ?? false), $task->done_at !== null, $task->dependencies->sortBy('id')->map(fn ($d) => $d->predecessor_id.$d->dependency_type.$d->lag_days)->implode(',')];
        }
        ksort($state);

        return $state;
    }
}

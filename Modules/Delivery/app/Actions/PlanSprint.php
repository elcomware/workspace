<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Sprint;
use Modules\Delivery\Models\Task;

/**
 * Sets the active sprint (v11 "Plan a sprint"): picked open tasks move into
 * it (Backlog → To do); open tasks dropped from it return to the backlog.
 */
final class PlanSprint
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ResolveSprint $sprints,
    ) {}

    /** @param list<int> $taskIds */
    public function handle(Organization $organization, Membership $actor, Project $project, string $name, string $goal, array $taskIds): Sprint
    {
        return DB::transaction(function () use ($organization, $actor, $project, $name, $goal, $taskIds): Sprint {
            $sprint = $this->sprints->handle($project, $name)
                ?? throw ValidationException::withMessages(['name' => 'Name the sprint.']);

            Sprint::query()->where('project_id', $project->id)->where('status', 'active')->whereKeyNot($sprint->id)->update(['status' => 'planned']);
            $sprint->forceFill(['goal' => trim($goal), 'status' => 'active', 'name' => trim($name)])->save();

            $backlog = UpdateTask::column($project, 'Backlog');
            $todo = UpdateTask::column($project, 'To do');
            $tasks = Task::query()->where('organization_id', $organization->id)->where('project_id', $project->id)->whereNull('done_at')->get();
            foreach ($tasks as $task) {
                if (in_array($task->id, $taskIds, true)) {
                    $task->forceFill([
                        'sprint_id' => $sprint->id,
                        'column_id' => $task->column_id === $backlog->id ? $todo->id : $task->column_id,
                    ])->save();
                } elseif ($task->sprint_id === $sprint->id) {
                    $task->forceFill(['sprint_id' => null, 'column_id' => $backlog->id])->save();
                }
            }

            $this->audit->record($organization, $actor, 'delivery.sprint.planned', 'sprint', $sprint->id, ['tasks' => count($taskIds)]);

            return $sprint;
        });
    }
}

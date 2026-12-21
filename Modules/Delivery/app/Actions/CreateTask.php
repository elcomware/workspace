<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\BoardColumn;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectPhase;
use Modules\Delivery\Models\Task;

final class CreateTask
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     column_id: int,
     *     phase_id: int|null,
     *     title: string,
     *     description: string|null,
     *     assignee_id: int|null,
     *     priority: int,
     *     points: int|null,
     *     starts: string|null,
     *     ends: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): Task
    {
        if ($project->organization_id !== $organization->id) {
            abort(404);
        }

        $column = BoardColumn::query()
            ->where('organization_id', $organization->id)
            ->where('project_id', $project->id)
            ->whereKey($data['column_id'])
            ->first();

        if (! $column instanceof BoardColumn) {
            throw ValidationException::withMessages(['column_id' => 'Selected column does not belong to this project.']);
        }

        if ($data['phase_id'] !== null && ! ProjectPhase::query()->where('organization_id', $organization->id)->where('project_id', $project->id)->whereKey($data['phase_id'])->exists()) {
            throw ValidationException::withMessages(['phase_id' => 'Selected phase does not belong to this project.']);
        }

        if ($data['assignee_id'] !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($data['assignee_id'])->exists()) {
            throw ValidationException::withMessages(['assignee_id' => 'Selected assignee must belong to this organisation.']);
        }

        $starts = $data['starts'] !== null && trim($data['starts']) !== '' ? Carbon::parse($data['starts'])->toDateString() : null;
        $ends = $data['ends'] !== null && trim($data['ends']) !== '' ? Carbon::parse($data['ends'])->toDateString() : null;
        if ($starts !== null && $ends !== null && $ends < $starts) {
            throw ValidationException::withMessages(['ends' => 'Task end date must be on or after the start date.']);
        }

        return DB::transaction(function () use ($organization, $actor, $project, $column, $data, $starts, $ends): Task {
            UpdateTask::reserveLane($column->id);
            $maxPos = Task::query()
                ->where('organization_id', $organization->id)
                ->where('project_id', $project->id)
                ->where('column_id', $column->id)
                ->max('position');

            $task = Task::create([
                'organization_id' => $organization->id,
                'project_id' => $project->id,
                'phase_id' => $data['phase_id'],
                'sprint_id' => null,
                'column_id' => $column->id,
                'parent_id' => null,
                'title' => trim($data['title']),
                'description' => $data['description'] !== null && trim($data['description']) !== '' ? trim($data['description']) : null,
                'assignee_id' => $data['assignee_id'],
                'priority' => max(1, min(5, $data['priority'])),
                'points' => $data['points'],
                'starts' => $starts,
                'ends' => $ends,
                'position' => (is_numeric($maxPos) ? (int) $maxPos : 0) + 1,
                'done_at' => strtolower($column->name) === 'done' ? now() : null,
            ]);

            $this->audit->record($organization, $actor, 'delivery.task.created', 'task', $task->id, [
                'project_id' => $project->id,
                'column_id' => $column->id,
            ]);

            return $task;
        });
    }
}

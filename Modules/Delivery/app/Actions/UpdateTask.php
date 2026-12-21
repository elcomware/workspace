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
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\TaskDependency;

/**
 * Edits a task from the board (v11 "Edit task"): details, assignee, lane,
 * sprint, priority, points and blocker. A task can't be completed while it is
 * blocked or waits for an unfinished predecessor.
 */
final class UpdateTask
{
    public const array PRIORITIES = ['Low' => 2, 'Medium' => 3, 'High' => 4];

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ResolveSprint $sprints,
    ) {}

    /**
     * @param  array{title?: string, description?: string|null, assignee_id?: int|null, lane?: string, ends?: string|null, sprint?: string, blocked?: string|null, priority?: string, points?: int}  $data
     */
    public function handle(Organization $organization, Membership $actor, Task $task, array $data): Task
    {
        $project = Project::query()->where('organization_id', $organization->id)->whereKey($task->project_id)->firstOrFail();

        $fields = [];
        if (array_key_exists('title', $data)) {
            $fields['title'] = trim($data['title']);
        }
        if (array_key_exists('description', $data)) {
            $fields['description'] = self::text($data['description']);
        }
        if (array_key_exists('assignee_id', $data)) {
            if ($data['assignee_id'] !== null && ! Membership::query()->where('organization_id', $organization->id)->whereKey($data['assignee_id'])->exists()) {
                throw ValidationException::withMessages(['assignee_id' => 'Selected assignee must belong to this organisation.']);
            }
            $fields['assignee_id'] = $data['assignee_id'];
        }
        if (array_key_exists('ends', $data)) {
            $fields['ends'] = $data['ends'] !== null && trim($data['ends']) !== '' ? Carbon::parse($data['ends'])->toDateString() : null;
            if ($fields['ends'] !== null && $task->starts !== null && $fields['ends'] < $task->starts->toDateString()) {
                $fields['starts'] = null;
            }
        }
        if (array_key_exists('blocked', $data)) {
            $fields['blocked'] = self::text($data['blocked']);
        }
        if (array_key_exists('priority', $data)) {
            $fields['priority'] = self::PRIORITIES[$data['priority']] ?? 3;
        }
        if (array_key_exists('points', $data)) {
            $fields['points'] = max(0, min(100, $data['points']));
        }
        if (array_key_exists('sprint', $data)) {
            $fields['sprint_id'] = $this->sprints->handle($project, $data['sprint'])?->id;
        }

        if (array_key_exists('lane', $data)) {
            $column = self::column($project, $data['lane']);
            $fields['column_id'] = $column->id;
            $done = EnsureStandardLanes::laneFor($column->name) === 'Done';
            if ($done && $task->done_at === null) {
                $blocked = array_key_exists('blocked', $fields) ? $fields['blocked'] : $task->blocked;
                self::assertCanFinish($task, $blocked);
            }
            $fields['done_at'] = $done ? ($task->done_at ?? now()) : null;
        }

        DB::transaction(function () use ($task, $fields, $organization, $actor): void {
            if (isset($fields['column_id']) && $fields['column_id'] !== $task->column_id) {
                self::reserveLane($fields['column_id']);
            }
            $details = Task::query()->whereKey($task->id)->lockForUpdate()->firstOrFail()->work_details ?? [];
            $task->forceFill($fields);
            $changed = array_keys($task->getDirty());
            if ($changed !== []) {
                $details['history'][] = ['by' => (string) $actor->id, 'at' => today()->toDateString(), 'message' => 'Updated '.str_replace('_id', '', implode(', ', $changed))];
                $task->work_details = $details;
            }
            $task->save();
            $this->audit->record($organization, $actor, 'delivery.task.updated', 'task', $task->id, ['fields' => array_keys($fields)]);
        });

        return $task;
    }

    /** Serialise admission to a lane inside the caller’s write transaction. */
    public static function reserveLane(int $id): void
    {
        $column = BoardColumn::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($column->wip_limit !== null && $column->tasks()->count() >= $column->wip_limit) {
            throw ValidationException::withMessages(['lane' => 'This lane has reached its work in progress limit.']);
        }
    }

    public static function column(Project $project, string $lane): BoardColumn
    {
        foreach (BoardColumn::query()->where('project_id', $project->id)->orderBy('position')->get() as $column) {
            if (EnsureStandardLanes::laneFor($column->name) === $lane) {
                return $column;
            }
        }

        throw ValidationException::withMessages(['lane' => 'This project has no '.$lane.' lane.']);
    }

    public static function assertCanFinish(Task $task, ?string $blocked): void
    {
        if ($blocked !== null && trim($blocked) !== '') {
            throw ValidationException::withMessages(['lane' => 'Clear the blocker before completing this task.']);
        }
        $waiting = TaskDependency::query()
            ->where('task_id', $task->id)
            ->whereIn('predecessor_id', Task::query()->whereNull('done_at')->select('id'))
            ->exists();
        if ($waiting) {
            throw ValidationException::withMessages(['lane' => 'Complete the linked predecessor first.']);
        }
    }

    private static function text(?string $value): ?string
    {
        return $value !== null && trim($value) !== '' ? trim($value) : null;
    }
}

<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\BoardColumn;
use Modules\Delivery\Models\Task;

final class MoveTaskColumn
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function handle(Organization $organization, Membership $actor, Task $task, int $columnId): Task
    {
        return DB::transaction(function () use ($organization, $actor, $task, $columnId): Task {
            $locked = Task::query()
                ->where('organization_id', $organization->id)
                ->whereKey($task->id)
                ->lockForUpdate()
                ->firstOrFail();

            $column = BoardColumn::query()
                ->where('organization_id', $organization->id)
                ->where('project_id', $locked->project_id)
                ->whereKey($columnId)
                ->first();

            if (! $column instanceof BoardColumn) {
                throw ValidationException::withMessages(['column_id' => 'Target column does not belong to this project.']);
            }

            if ($locked->column_id !== $column->id) {
                UpdateTask::reserveLane($column->id);
            }
            $isDone = strtolower($column->name) === 'done';
            if ($isDone && $locked->done_at === null) {
                UpdateTask::assertCanFinish($locked, $locked->blocked);
            }
            $locked->forceFill([
                'column_id' => $column->id,
                'done_at' => $isDone ? ($locked->done_at ?? now()) : null,
            ])->save();

            $this->audit->record($organization, $actor, 'delivery.task.moved', 'task', $locked->id, [
                'column_id' => $column->id,
                'column_name' => $column->name,
            ]);

            return $locked;
        });
    }
}

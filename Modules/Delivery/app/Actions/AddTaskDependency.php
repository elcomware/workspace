<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\TaskDependency;

final class AddTaskDependency
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Prevents self-dependencies and circular dependency chains via BFS/DFS traversal.
     */
    public function handle(
        Organization $organization,
        Membership $actor,
        Task $task,
        int $predecessorId,
        int $lagDays = 0,
        string $dependencyType = 'FS',
    ): TaskDependency {
        if ($task->organization_id !== $organization->id) {
            abort(404);
        }

        if ($task->id === $predecessorId) {
            throw ValidationException::withMessages(['predecessor_id' => 'A task cannot depend on itself.']);
        }

        $predecessor = Task::query()
            ->where('organization_id', $organization->id)
            ->where('project_id', $task->project_id)
            ->whereKey($predecessorId)
            ->first();

        if (! $predecessor instanceof Task) {
            throw ValidationException::withMessages(['predecessor_id' => 'Predecessor task must belong to the same project.']);
        }

        // Check if adding (task -> predecessor) creates a cycle:
        // If $task is reachable from $predecessor following predecessor edges, adding this edge closes a cycle.
        $edges = TaskDependency::query()
            ->where('organization_id', $organization->id)
            ->get(['task_id', 'predecessor_id']);

        /** @var array<int, array<int, int>> $adjacency */
        $adjacency = [];
        foreach ($edges as $edge) {
            $adjacency[$edge->task_id][] = $edge->predecessor_id;
        }

        $visited = [];
        $stack = [$predecessor->id];
        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current === $task->id) {
                throw ValidationException::withMessages(['predecessor_id' => 'This dependency would create a circular chain.']);
            }
            if (isset($visited[$current])) {
                continue;
            }
            $visited[$current] = true;
            foreach ($adjacency[$current] ?? [] as $next) {
                $stack[] = $next;
            }
        }

        return DB::transaction(function () use ($organization, $actor, $task, $predecessor, $lagDays, $dependencyType): TaskDependency {
            $dependency = TaskDependency::query()->updateOrCreate(
                [
                    'organization_id' => $organization->id,
                    'task_id' => $task->id,
                    'predecessor_id' => $predecessor->id,
                ],
                [
                    'lag_days' => $lagDays,
                    'dependency_type' => strtoupper(substr($dependencyType, 0, 2)),
                ],
            );

            $this->audit->record($organization, $actor, 'delivery.task_dependency.added', 'task_dependency', $dependency->id, [
                'task_id' => $task->id,
                'predecessor_id' => $predecessor->id,
            ]);

            return $dependency;
        });
    }
}

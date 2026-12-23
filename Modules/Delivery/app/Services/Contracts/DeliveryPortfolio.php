<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\Portfolio;
use App\Contracts\Delivery\PortfolioLane;
use App\Contracts\Delivery\PortfolioProject;
use App\Contracts\Delivery\PortfolioSnapshot;
use App\Contracts\Delivery\PortfolioTask;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use Illuminate\Support\Facades\DB;

/** Delivery's implementation of the core portfolio read model. */
final class DeliveryPortfolio implements PortfolioSnapshot
{
    /** @var array<int, Portfolio> */
    private array $cache = [];

    public function portfolio(int $organizationId): Portfolio
    {
        if (isset($this->cache[$organizationId])) {
            return $this->cache[$organizationId];
        }

        return $this->cache[$organizationId] = $this->build($organizationId);
    }

    /** @return array{portfolio:Portfolio,assigned_total:int,assigned_page:int,assigned_last_page:int} */
    public function assigned(int $organizationId, int $memberId, int $page, ?int $focus): array
    {
        $assigned = DB::table('tasks')->where('organization_id', $organizationId)->where('assignee_id', $memberId)
            ->when($focus !== null, fn ($q) => $q->where('id', $focus))
            ->orderByRaw('case when done_at is null then 0 else 1 end')->orderBy('ends')->orderBy('id')
            ->paginate(25, ['id', 'project_id'], page: max(1, $page));
        $taskIds = array_map('intval', array_column($assigned->items(), 'id'));
        $projectIds = array_values(array_unique(array_map('intval', array_column($assigned->items(), 'project_id'))));

        return ['portfolio' => $this->build($organizationId, $projectIds, $taskIds, $memberId), 'assigned_total' => $assigned->total(), 'assigned_page' => $assigned->currentPage(), 'assigned_last_page' => $assigned->lastPage()];
    }

    /** @param list<int>|null $projectIds
     * @param  list<int>|null  $taskIds
     */
    private function build(int $organizationId, ?array $projectIds = null, ?array $taskIds = null, ?int $assignedMember = null): Portfolio
    {
        if ($taskIds === []) {
            return new Portfolio;
        }
        $lanes = [];
        $laneStatus = [];
        $columns = DB::table('board_columns')
            ->where('organization_id', $organizationId)
            ->when($projectIds !== null, fn ($q) => $q->whereIn('project_id', $projectIds ?? []))
            ->orderBy('position')->orderBy('id')
            ->get(['id', 'project_id', 'name']);
        foreach ($columns as $column) {
            $lane = new PortfolioLane((int) $column->id, (string) $column->name, self::lane((string) $column->name));
            $lanes[(int) $column->project_id][] = $lane;
            $laneStatus[$lane->id] = $lane->status;
        }

        $projects = [];
        $rows = DB::table('projects')
            ->leftJoin('accounts', 'accounts.id', '=', 'projects.account_id')
            ->leftJoin('memberships', 'memberships.id', '=', 'projects.manager_id')
            ->leftJoin('users', 'users.id', '=', 'memberships.user_id')
            ->where('projects.organization_id', $organizationId)
            ->when($projectIds !== null, fn ($q) => $q->whereIn('projects.id', $projectIds ?? []))
            ->when($assignedMember !== null, fn ($q) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('tasks as assigned')->whereColumn('assigned.organization_id', 'projects.organization_id')->whereColumn('assigned.project_id', 'projects.id')->where('assigned.assignee_id', $assignedMember)))
            ->orderByDesc('projects.id')
            ->get(['projects.id', 'projects.code', 'projects.name', 'projects.status', 'projects.stage', 'projects.starts', 'projects.ends', 'projects.manager_id', 'accounts.name as client', 'users.name as lead']);
        foreach ($rows as $p) {
            $projects[] = new PortfolioProject(
                id: (int) $p->id,
                code: (string) $p->code,
                name: (string) $p->name,
                client: (string) ($p->client ?? ''),
                status: (string) $p->status,
                phase: self::phase((string) ($p->stage ?? $p->status)),
                leadMemberId: $p->manager_id !== null ? (int) $p->manager_id : null,
                leadName: $p->lead !== null ? (string) $p->lead : null,
                starts: self::day($p->starts),
                due: self::day($p->ends),
                lanes: $lanes[(int) $p->id] ?? [],
            );
        }

        $tasks = [];
        $rows = DB::table('tasks')
            ->leftJoin('memberships', 'memberships.id', '=', 'tasks.assignee_id')
            ->leftJoin('users', 'users.id', '=', 'memberships.user_id')
            ->leftJoin('sprints', 'sprints.id', '=', 'tasks.sprint_id')
            ->where('tasks.organization_id', $organizationId)
            ->when($taskIds !== null, fn ($q) => $q->whereIn('tasks.id', $taskIds ?? []))
            ->when($assignedMember !== null, fn ($q) => $q->where('tasks.assignee_id', $assignedMember))
            ->orderBy('tasks.ends')->orderBy('tasks.id')
            ->get(['tasks.id', 'tasks.project_id', 'tasks.column_id', 'tasks.title', 'tasks.description', 'tasks.priority', 'tasks.points', 'tasks.starts', 'tasks.ends', 'tasks.assignee_id', 'tasks.done_at', 'users.name as assignee', 'sprints.number as sprint', 'sprints.name as sprint_name']);
        foreach ($rows as $t) {
            $status = $t->done_at !== null ? 'Done' : ($laneStatus[(int) $t->column_id] ?? 'To do');
            $tasks[] = new PortfolioTask(
                id: (int) $t->id,
                projectId: (int) $t->project_id,
                laneId: (int) $t->column_id,
                title: (string) $t->title,
                description: (string) ($t->description ?? ''),
                status: $status,
                priority: self::priority((int) $t->priority),
                points: (int) ($t->points ?? 0),
                starts: self::day($t->starts),
                due: self::day($t->ends),
                assigneeMemberId: $t->assignee_id !== null ? (int) $t->assignee_id : null,
                assigneeName: $t->assignee !== null ? (string) $t->assignee : null,
                sprint: $t->sprint_name !== null ? (string) $t->sprint_name : ($t->sprint !== null ? 'Sprint '.$t->sprint : null),
                done: $status === 'Done',
            );
        }

        return new Portfolio($projects, $tasks);
    }

    public function priorities(PriorityContext $context): array
    {
        $portfolio = $this->portfolio($context->organizationId);
        $manage = $context->can('delivery.manage');
        $owner = fn (?int $id, ?string $name) => $id !== null && $id === $context->memberId ? 'You' : ($name ?? 'Unassigned');
        $rows = [];

        foreach ($portfolio->tasks as $task) {
            $mine = $task->assigneeMemberId !== null && $task->assigneeMemberId === $context->memberId;
            if ($task->done || (! $mine && ! $manage)) {
                continue;
            }
            $rows[] = new PriorityItem(
                key: 'task-'.$task->id,
                group: 'Tasks',
                icon: 'CircleDashed',
                title: $task->title,
                detail: implode(' · ', [$owner($task->assigneeMemberId, $task->assigneeName), $task->status, $task->priority.' priority']),
                href: $mine ? '/dashboard?view=mine&task='.$task->id : $context->url('delivery', 'board', ['project' => $task->projectId]),
                date: $task->due,
                ownerMemberId: $task->assigneeMemberId,
                review: $task->status === 'Review',
                priority: $task->priority,
            );
        }

        if (! $manage) {
            return $rows;
        }

        foreach ($portfolio->projects as $project) {
            if ($project->phase === 'Complete') {
                continue;
            }
            $rows[] = new PriorityItem(
                key: 'project-'.$project->id,
                group: 'Projects',
                icon: 'FolderKanban',
                title: $project->name,
                detail: implode(' · ', array_filter([$project->phase, $project->client, $owner($project->leadMemberId, $project->leadName)])),
                href: $context->url('delivery', null, ['project' => $project->id]),
                date: $project->due,
                ownerMemberId: $project->leadMemberId,
            );
        }

        $deliverables = DB::table('deliverables')
            ->join('projects', 'projects.id', '=', 'deliverables.project_id')
            ->where('deliverables.organization_id', $context->organizationId)
            ->whereIn('deliverables.status', ['in_review', 'changes_requested'])
            ->get(['deliverables.id', 'deliverables.title', 'deliverables.status', 'deliverables.due_on', 'projects.name as project', 'projects.manager_id']);
        foreach ($deliverables as $d) {
            $rows[] = new PriorityItem(
                key: 'file-'.$d->id,
                group: 'Deliverables',
                icon: 'FileCheck2',
                title: (string) $d->title,
                detail: ($d->status === 'in_review' ? 'Awaiting client review' : 'Changes requested').' · '.$d->project,
                href: $context->url('delivery', 'control'),
                date: self::day($d->due_on),
                ownerMemberId: $d->manager_id !== null ? (int) $d->manager_id : null,
                review: true,
                urgent: $d->status === 'changes_requested',
            );
        }

        return $rows;
    }

    /** @return 'Backlog'|'To do'|'In progress'|'Review'|'Done' */
    public static function lane(string $column): string
    {
        $name = strtolower($column);

        return match (true) {
            str_contains($name, 'done') || str_contains($name, 'complete') => 'Done',
            str_contains($name, 'review') || str_contains($name, 'qa') => 'Review',
            str_contains($name, 'progress') || str_contains($name, 'doing') => 'In progress',
            str_contains($name, 'backlog') => 'Backlog',
            default => 'To do',
        };
    }

    /** Stored 1–5; Low ≤ 2, Medium 3, High ≥ 4. @return 'Low'|'Medium'|'High' */
    /** @return 'High'|'Medium'|'Low' */
    public static function priority(int $value): string
    {
        return $value >= 4 ? 'High' : ($value === 3 ? 'Medium' : 'Low');
    }

    /** @return 'Discover'|'Develop'|'Deploy'|'Complete' */
    private static function phase(string $status): string
    {
        return match (strtolower($status)) {
            'planning', 'proposed', 'discover', 'discovery' => 'Discover',
            'deploy', 'deploying', 'handover', 'closing' => 'Deploy',
            'complete', 'completed', 'closed', 'cancelled' => 'Complete',
            default => 'Develop',
        };
    }

    private static function day(mixed $value): ?string
    {
        return $value !== null && $value !== '' ? substr((string) $value, 0, 10) : null;
    }
}

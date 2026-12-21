<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\InitiativeProjectHealth;
use App\Contracts\Delivery\InitiativeProjects;
use App\Contracts\Sales\ClientAccounts;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;

/**
 * Delivery's implementation of InitiativeProjects, exposing project health,
 * task completion and overdue counts without leaking Delivery models.
 */
final class DeliveryInitiativeProjects implements InitiativeProjects
{
    public function __construct(private readonly ClientAccounts $accounts) {}

    public function allForOrganization(int $organizationId): array
    {
        $projects = Project::query()
            ->where('organization_id', $organizationId)
            ->orderBy('code')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'account_id', 'status', 'starts', 'ends']);

        return $this->hydrate($organizationId, $projects);
    }

    public function byIds(int $organizationId, array $projectIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $projectIds)));
        if ($ids === []) {
            return [];
        }

        $projects = Project::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $ids)
            ->get(['id', 'code', 'name', 'account_id', 'status', 'starts', 'ends']);

        $result = [];
        foreach ($this->hydrate($organizationId, $projects) as $summary) {
            $result[$summary->id] = $summary;
        }

        return $result;
    }

    /**
     * @param  iterable<Project>  $projects
     * @return list<InitiativeProjectHealth>
     */
    private function hydrate(int $organizationId, iterable $projects): array
    {
        $list = [];
        $projectIds = [];
        foreach ($projects as $project) {
            $list[] = $project;
            $projectIds[] = (int) $project->id;
        }
        if ($list === []) {
            return [];
        }

        $clientNames = $this->accounts->names($organizationId);
        $today = now()->toDateString();

        $taskRows = DB::table('tasks as t')
            ->join('board_columns as bc', 'bc.id', '=', 't.column_id')
            ->where('t.organization_id', $organizationId)
            ->whereIn('t.project_id', $projectIds)
            ->get(['t.project_id', 'bc.name as column_name', 't.ends', 't.done_at']);

        $totals = [];
        $done = [];
        $overdue = [];
        foreach ($taskRows as $row) {
            $pid = (int) $row->project_id;
            $col = strtolower(trim((string) $row->column_name));
            $isDone = $row->done_at !== null || in_array($col, ['done', 'closed', 'complete', 'completed', 'released'], true);
            $totals[$pid] = ($totals[$pid] ?? 0) + 1;
            if ($isDone) {
                $done[$pid] = ($done[$pid] ?? 0) + 1;
            } elseif ($row->ends !== null && (string) $row->ends < $today) {
                $overdue[$pid] = ($overdue[$pid] ?? 0) + 1;
            }
        }

        $out = [];
        foreach ($list as $project) {
            $pid = (int) $project->id;
            $tTotal = $totals[$pid] ?? 0;
            $tDone = $done[$pid] ?? 0;
            $tOverdue = $overdue[$pid] ?? 0;
            $status = strtolower((string) $project->status);
            $ends = $project->ends->toDateString();
            $progress = $tTotal > 0 ? (int) round(($tDone / $tTotal) * 100) : ($status === 'closed' || $status === 'completed' ? 100 : 0);

            /** @var 'on_track'|'at_risk'|'off_track'|'completed' $health */
            $health = match (true) {
                in_array($status, ['closed', 'completed'], true) => 'completed',
                $tOverdue >= 2 || ($ends < $today && $progress < 100) => 'off_track',
                $tOverdue === 1 || $status === 'on_hold' => 'at_risk',
                default => 'on_track',
            };

            $out[] = new InitiativeProjectHealth(
                id: $pid,
                code: (string) $project->code,
                name: (string) $project->name,
                status: $status,
                health: $health,
                progressPercent: $progress,
                starts: $project->starts->toDateString(),
                ends: $ends,
                tasksTotal: $tTotal,
                tasksDone: $tDone,
                overdueTasks: $tOverdue,
                client: $clientNames[(int) $project->account_id] ?? 'Client',
            );
        }

        return $out;
    }
}

<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Delivery\ProjectSummary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Models\Project;

/** Delivery's implementation of the core project portfolio. */
final class DeliveryProjectPortfolio implements ProjectPortfolio
{
    public function __construct(private readonly ClientProjects $projects) {}

    public function projects(int $organizationId): array
    {
        $status = Project::query()->where('organization_id', $organizationId)->pluck('status', 'id')->all();
        $rows = [];
        foreach ($this->projects->projects($organizationId) as $project) {
            $rows[] = new ProjectSummary(
                id: $project->id,
                name: $project->name,
                code: $project->code,
                accountId: $project->accountId,
                client: $project->client,
                status: (string) ($status[$project->id] ?? 'active'),
                due: $project->due,
                tasksTotal: $project->tasksTotal,
                tasksDone: $project->tasksDone,
            );
        }

        return $rows;
    }

    public function signedCampaignProjectCounts(int $organizationId, Builder $signedContracts): array
    {
        return DB::table('projects as p')
            ->joinSub($signedContracts, 'signed', fn ($join) => $join->on('signed.organization_id', '=', 'p.organization_id')
                ->on('signed.account_id', '=', 'p.account_id')->on('signed.contract_id', '=', 'p.contract_id'))
            ->where('p.organization_id', $organizationId)->groupBy('signed.campaign_id')
            ->select('signed.campaign_id')->selectRaw('COUNT(DISTINCT p.id) as project_count')
            ->pluck('project_count', 'campaign_id')->mapWithKeys(fn ($count, $campaign) => [(int) $campaign => (int) $count])->all();
    }

    public function taskStatusCounts(int $organizationId): array
    {
        $counts = array_fill_keys(EnsureStandardLanes::LANES, 0);
        $rows = DB::table('tasks')
            ->join('board_columns', 'board_columns.id', '=', 'tasks.column_id')
            ->where('tasks.organization_id', $organizationId)
            ->get(['board_columns.name']);
        foreach ($rows as $row) {
            $lane = EnsureStandardLanes::laneFor((string) $row->name) ?? 'To do';
            $counts[$lane]++;
        }

        return $counts;
    }
}

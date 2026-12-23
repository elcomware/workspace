<?php

namespace Modules\Delivery\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Support\ClientSupport;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Modules\Delivery\Actions\EnsureStandardLanes;
use Modules\Delivery\Actions\ResolveSprint;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectBaseline;
use Modules\Delivery\Models\ProjectForecast;
use Modules\Delivery\Models\Sprint;
use Modules\Delivery\Models\TaskDependency;
use Modules\Delivery\Models\VersionComment;
use Modules\Delivery\Services\Contracts\DeliveryClientProjects;
use Modules\Delivery\Services\Contracts\DeliveryPortfolio;

/**
 * Props of the delivery desk (v11 office projects / board / client preview),
 * shaped like the prototype model: string ids, lanes, stages and versions.
 */
final class DeliveryDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly MemberDirectory $members,
        private readonly ClientAccounts $accounts,
        private readonly ClientSupport $support,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership, ?string $view = null, ?int $projectId = null): array
    {
        return $this->read($organization, $membership, $view, $projectId)->props;
    }

    public function read(Organization $organization, Membership $membership, ?string $view = null, ?int $projectId = null): DeliveryDashboardResult
    {
        $names = $this->members->displayNames($organization->id);
        $clients = $this->accounts->names($organization->id);

        $list = ! $projectId && in_array($view, ['projects', 'mine'], true) && ! in_array((string) request()->string('portfolio'), ['capacity', 'timeline'], true);
        $page = $list ? app(PortfolioPage::class)->forMember($membership, $names, $clients, $view === 'mine' ? 'mine' : 'all') : null;
        $projects = Project::query()
            ->when($page !== null, fn ($q) => $q->whereKey($page['ids']))
            ->where('organization_id', $organization->id)
            // The ordinary paginated portfolio renders only summary rows and
            // PortfolioData metrics. Detail views retain their complete graph.
            ->with($page !== null
                ? ['columns', 'tasks', 'baselines', 'deliverables.versions']
                : [
                    'columns',
                    'members',
                    'sprints',
                    'tasks.dependencies',
                    'baselines.forecasts',
                    'deliverables.versions.comments',
                ])
            ->orderBy('id')
            ->get();

        $projectRows = [];
        $taskRows = [];
        $openTasks = 0;
        $published = 0;
        foreach ($projects as $project) {
            $laneOf = [];
            $lanes = [];
            foreach ($project->columns as $column) {
                $lane = EnsureStandardLanes::laneFor($column->name);
                $laneOf[$column->id] = $lane ?? 'To do';
                if ($lane !== null && ! isset($lanes[$lane])) {
                    $lanes[$lane] = $column->id;
                }
            }
            $sprintNames = [];
            $active = null;
            foreach ($page !== null ? [] : $project->sprints as $sprint) {
                $sprintNames[$sprint->id] = ResolveSprint::nameOf($sprint);
                if ($sprint->status === 'active') {
                    $active = $sprint;
                }
            }

            foreach ($project->tasks as $task) {
                $status = $task->done_at !== null ? 'Done' : ($laneOf[$task->column_id] ?? 'To do');
                if ($status !== 'Done') {
                    $openTasks++;
                }
                $taskRows[] = [
                    'id' => (string) $task->id,
                    'projectId' => (string) $project->id,
                    'title' => $task->title,
                    'description' => (string) $task->description,
                    'assignee' => $task->assignee_id !== null ? (string) $task->assignee_id : '',
                    'due' => $task->ends?->toDateString() ?? '',
                    'sprint' => $task->sprint_id !== null ? ($sprintNames[$task->sprint_id] ?? '') : '',
                    'status' => $status,
                    'points' => (int) $task->points,
                    'priority' => DeliveryPortfolio::priority($task->priority),
                    'blocked' => (string) $task->blocked,
                    'after' => $page !== null ? [] : array_values(array_map(static fn (TaskDependency $d): string => (string) $d->predecessor_id, $task->dependencies->all())),
                ];
            }

            $versions = [];
            foreach ($project->deliverables as $deliverable) {
                foreach ($deliverable->versions as $version) {
                    if ($version->published_at !== null) {
                        $published++;
                    }
                    if ($page === null) {
                        $version->setRelation('deliverable', $deliverable);
                        $versions[] = self::version($version);
                    }
                }
            }
            usort($versions, static fn (array $a, array $b): int => strcmp($b['created'], $a['created']));

            $projectRows[] = [
                'id' => (string) $project->id,
                'code' => $project->code,
                'leadId' => '',
                'team' => $page !== null ? [] : $project->members->pluck('member_id')->unique()->map(fn ($id) => (string) $id)->values()->all(),
                'accountId' => (string) $project->account_id,
                'name' => $project->name,
                'client' => $clients[$project->account_id] ?? 'Client',
                'owner' => (string) $project->manager_id,
                'start' => $project->starts->toDateString(),
                'due' => $project->ends?->toDateString() ?? '',
                'description' => (string) $project->description,
                'stage' => $project->stage,
                'status' => $project->status,
                'sprint' => $active instanceof Sprint ? ResolveSprint::nameOf($active) : '',
                'sprintGoal' => $active instanceof Sprint ? $active->goal : '',
                'clientAccess' => $project->client_access,
                'versions' => $versions,
                'lanes' => $lanes,
                'baselines' => $page !== null ? [] : self::baselines($project),
            ];
        }

        $messages = [];
        if (in_array($view, ['client', 'projects', null], true) && $projectId !== null) {
            $client = null;
            foreach ($projectRows as $row) {
                if ($row['id'] === (string) $projectId) {
                    $client = $row['client'];
                }
            }
            foreach ($this->support->conversation($organization->id, $projectId) as $message) {
                $messages[] = [
                    'id' => (string) $message->id,
                    'projectId' => (string) $projectId,
                    'body' => $message->body,
                    'at' => $message->at,
                    'from' => $message->fromClient ? 'client' : 'team',
                    'author' => $message->fromClient ? ($client ?? $message->author) : 'Elcomware',
                ];
            }
        }

        $members = [];
        foreach ($names as $id => $name) {
            $members[] = ['id' => (string) $id, 'name' => $name, 'role' => ''];
        }
        $accounts = [];
        foreach ($clients as $id => $name) {
            $accounts[] = ['id' => (string) $id, 'name' => $name];
        }

        $permissions = $this->access->effectivePermissionCodes($membership);

        return new DeliveryDashboardResult([
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'portfolioPage' => $page,
            'projects' => $projectRows,
            'tasks' => $taskRows,
            'members' => $members,
            'accounts' => $accounts,
            'messages' => $messages,
            'me' => (string) $membership->id,
            'today' => Carbon::today()->toDateString(),
            'canManage' => in_array('delivery.manage', $permissions, true) || in_array('access.manage', $permissions, true),
            'stats' => [
                'active_projects' => $projects->where('status', 'active')->count(),
                'open_tasks' => $openTasks,
                'published_deliverables' => $published,
            ],
        ], $page !== null ? $projects : null);
    }

    /** @return array<string, mixed> */
    public static function version(DeliverableVersion $version): array
    {
        return [
            'id' => (string) $version->id,
            'title' => DeliveryClientProjects::versionTitle($version),
            'url' => (string) $version->url,
            'description' => (string) $version->description,
            'created' => $version->created_at->toIso8601String(),
            'shared' => $version->published_at !== null,
            'status' => DeliveryClientProjects::reviewLabel($version->review_status),
            'comments' => array_values(array_map(static fn (VersionComment $c): array => [
                'id' => (string) $c->id,
                'author' => $c->author,
                'body' => $c->body,
                'at' => $c->created_at->toIso8601String(),
            ], $version->comments->all())),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function baselines(Project $project): array
    {
        $rows = [];
        foreach ($project->baselines as $baseline) {
            /** @var ProjectBaseline $baseline */
            $latest = $baseline->forecasts->first();
            $rows[] = [
                'id' => $baseline->id,
                'revision' => $baseline->revision,
                'budget' => (string) $baseline->budget,
                'target_finish' => $baseline->target_finish->toDateString(),
                'quality_target' => (string) $baseline->quality_target,
                'latest_forecast' => $latest instanceof ProjectForecast ? [
                    'id' => $latest->id,
                    'measured_on' => $latest->measured_on->toDateString(),
                    'estimated_cost' => (string) $latest->estimated_cost,
                    'estimated_finish' => $latest->estimated_finish->toDateString(),
                    'quality_score' => (string) $latest->quality_score,
                    'explanation' => $latest->explanation,
                    'cost_variance' => number_format((float) $latest->estimated_cost - (float) $baseline->budget, 2, '.', ''),
                    'finish_variance_days' => (int) $baseline->target_finish->diffInDays($latest->estimated_finish, false),
                    'quality_variance' => number_format((float) $latest->quality_score - (float) $baseline->quality_target, 2, '.', ''),
                ] : null,
            ];
        }

        return $rows;
    }
}

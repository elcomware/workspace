<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Delivery\ClientComment;
use App\Contracts\Delivery\ClientProject;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ClientVersion;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Sales\ClientAccounts;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Actions\WriteRegister;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Models\VersionComment;
use Modules\Delivery\Services\ClientNews;
use Modules\Delivery\Services\GateData;

/** Delivery's implementation of the core client project read/answer model. */
final class DeliveryClientProjects implements ClientProjects
{
    public function __construct(
        private readonly ClientAccounts $accounts,
        private readonly MemberDirectory $members,
    ) {}

    public function projects(int $organizationId): array
    {
        $projects = Project::query()->where('organization_id', $organizationId)->orderBy('name')->get();

        return $this->summaries($organizationId, array_values($projects->all()));
    }

    /**
     * @param  list<int>  $projectIds
     * @return list<ClientProject>
     */
    public function sharedProjects(int $organizationId, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $projects = Project::query()->where('organization_id', $organizationId)
            ->where('client_access', true)->whereIntegerInRaw('id', $projectIds)->orderBy('name')->get();

        return $this->summaries($organizationId, array_values($projects->all()));
    }

    public function invitationChoices(int $organizationId, string $search): array
    {
        $projects = Project::query()->where('organization_id', $organizationId)->where('client_access', true)
            ->where(fn ($query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('code', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->limit(25)->get();

        return $this->summaries($organizationId, array_values($projects->all()));
    }

    public function find(int $organizationId, int $projectId): ?ClientProject
    {
        $project = Project::query()->where('organization_id', $organizationId)->whereKey($projectId)->first();

        return $project instanceof Project ? ($this->summaries($organizationId, [$project])[0] ?? null) : null;
    }

    public function sharedVersions(int $organizationId, int $projectId): array
    {
        $project = Project::query()->where('organization_id', $organizationId)->whereKey($projectId)->first();
        if (! $project instanceof Project || ! $project->client_access) {
            return [];
        }

        $versions = DeliverableVersion::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('published_at')
            ->whereIn('deliverable_id', Deliverable::query()->where('project_id', $projectId)->select('id'))
            ->with(['deliverable', 'comments'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($versions as $version) {
            $comments = [];
            foreach ($version->comments as $comment) {
                $comments[] = new ClientComment($comment->id, $comment->author, $comment->body, $comment->created_at->toIso8601String(), $comment->from_client);
            }
            $rows[] = new ClientVersion(
                id: $version->id,
                title: self::versionTitle($version),
                url: $version->file_id ? 'versions/'.$version->id.'/asset' : (string) $version->url,
                description: (string) $version->description,
                created: $version->created_at->toIso8601String(),
                status: self::reviewLabel($version->review_status),
                comments: $comments,
            );
        }

        return $rows;
    }

    public function recentSharedVersions(int $organizationId, int $projectId): array
    {
        if (! Project::query()->where('organization_id', $organizationId)->whereKey($projectId)->where('client_access', true)->exists()) {
            return [];
        }
        $versions = DeliverableVersion::query()->where('organization_id', $organizationId)->whereNotNull('published_at')->whereIn('deliverable_id', Deliverable::query()->where('project_id', $projectId)->select('id'))->with('deliverable:id,title')->orderByDesc('created_at')->orderByDesc('id')->limit(2)->get();

        return array_values($versions->map(fn (DeliverableVersion $version) => ['id' => $version->id, 'title' => self::versionTitle($version), 'created' => $version->created_at->toIso8601String(), 'status' => self::reviewLabel($version->review_status), 'native' => $version->file_id !== null])->all());
    }

    public function respond(int $organizationId, int $projectId, int $versionId, string $author, string $body, ?string $decision = null): bool
    {
        return DB::transaction(function () use ($organizationId, $projectId, $versionId, $author, $body, $decision): bool {
            $version = DeliverableVersion::query()
                ->where('organization_id', $organizationId)
                ->whereKey($versionId)
                ->whereNotNull('published_at')
                ->whereIn('deliverable_id', Deliverable::query()->where('project_id', $projectId)->select('id'))
                ->lockForUpdate()
                ->first();
            $open = Project::query()->where('organization_id', $organizationId)->whereKey($projectId)->where('client_access', true)->exists();
            if (! $version instanceof DeliverableVersion || ! $open) {
                return false;
            }

            if ($decision !== null) {
                $version->forceFill(['review_status' => $decision])->save();
                Deliverable::query()->whereKey($version->deliverable_id)->update([
                    'status' => $decision === 'approved' ? 'approved' : 'changes_requested',
                ]);
            }

            $label = $decision !== null ? self::reviewLabel($decision) : null;
            $text = implode(' · ', array_filter([$label, trim($body)], static fn (?string $part): bool => $part !== null && $part !== ''));
            if ($text !== '') {
                VersionComment::create([
                    'organization_id' => $organizationId,
                    'version_id' => $version->id,
                    'author' => $author,
                    'from_client' => true,
                    'body' => $text,
                ]);
            }

            return true;
        });
    }

    /** "Admissions journey · version 1" */
    public static function versionTitle(DeliverableVersion $version): string
    {
        return $version->deliverable->title.' · version '.$version->revision;
    }

    /** @return 'Pending'|'Approved'|'Changes requested' */
    public static function reviewLabel(string $status): string
    {
        return match ($status) {
            'approved' => 'Approved',
            'changes_requested' => 'Changes requested',
            default => 'Pending',
        };
    }

    /**
     * @param  list<Project>  $projects
     * @return list<ClientProject>
     */
    private function summaries(int $organizationId, array $projects): array
    {
        if ($projects === []) {
            return [];
        }
        $clients = $this->accounts->names($organizationId);
        $names = $this->members->displayNames($organizationId);
        $ids = array_map(static fn (Project $p): int => $p->id, $projects);

        $total = [];
        $done = [];
        $tasks = Task::query()
            ->where('organization_id', $organizationId)
            ->whereIn('project_id', $ids)
            ->with('column')
            ->get(['id', 'project_id', 'column_id', 'done_at']);
        foreach ($tasks as $task) {
            $total[$task->project_id] = ($total[$task->project_id] ?? 0) + 1;
            if ($task->done_at !== null || strtolower($task->column->name) === 'done') {
                $done[$task->project_id] = ($done[$task->project_id] ?? 0) + 1;
            }
        }

        $rows = [];
        foreach ($projects as $project) {
            $rows[] = new ClientProject(
                id: $project->id,
                code: $project->code,
                name: $project->name,
                accountId: $project->account_id,
                client: $clients[$project->account_id] ?? 'Client',
                ownerMemberId: $project->manager_id,
                ownerName: $names[$project->manager_id] ?? 'Elcomware team',
                due: $project->ends?->toDateString(),
                stage: $project->stage,
                clientAccess: $project->client_access,
                tasksTotal: $total[$project->id] ?? 0,
                tasksDone: $done[$project->id] ?? 0,
            );
        }

        return $rows;
    }

    public function updates(int $organizationId, int $projectId): array
    {
        if (! Project::where('organization_id', $organizationId)->where('client_access', true)->whereKey($projectId)->exists()) {
            return [];
        }

        return app(GateData::class)->shared($projectId) + ['news' => app(ClientNews::class)->feed($organizationId, $projectId)];
    }

    public function sharedAsset(int $organizationId, int $projectId, int $versionId): ?int
    {
        if (! Project::where('organization_id', $organizationId)->where('client_access', true)->whereKey($projectId)->exists()) {
            return null;
        }

        $asset = DeliverableVersion::where('organization_id', $organizationId)->whereIn('deliverable_id', Deliverable::where('project_id', $projectId)->select('id'))->whereNotNull('published_at')->find($versionId)?->file_id;

        return $asset && app(MediaAssets::class)->availableForClient($organizationId, $projectId, $asset) ? $asset : null;
    }

    public function decideUpdate(int $organizationId, int $projectId, string $kind, int $id, int $revision, bool $approve, string $comment, int $userId): void
    {
        DB::transaction(function () use ($organizationId, $projectId, $kind, $id, $revision, $approve, $comment, $userId) {
            Project::where('organization_id', $organizationId)->where('client_access', true)->lockForUpdate()->findOrFail($projectId);
            if ($kind === 'change') {
                DB::table('delivery_records')->where('project_id', $projectId)->where('kind', 'Change')->where('shared', true)->where('status', 'Awaiting client')->where('id', $id)->lockForUpdate()->firstOrFail();
                app(WriteRegister::class)->clientDecision($projectId, $id, $revision, $approve, $comment, $userId);

                return;
            }
            $gate = DB::table('phase_gates')->where('project_id', $projectId)->where('id', $id)->where('revision', $revision)->where('shared', true)->where('approval', true)->whereNull('response')->lockForUpdate()->firstOrFail();
            abort_if(DB::table('phase_gates')->where('phase_id', $gate->phase_id)->where('revision', '>', $revision)->exists(), 409);
            DB::table('phase_gates')->where('id', $id)->update(['response' => $approve ? 'Approved' : 'Changes requested', 'comment' => $comment, 'client_id' => $userId, 'responded_at' => now()]);
        });
    }

    public function markUpdatesSeen(int $organizationId, int $projectId): void
    {
        DB::table('project_client_posts')->where('project_id', $projectId)->whereIn('project_id', Project::where('organization_id', $organizationId)->where('client_access', true)->select('id'))->whereNull('seen_at')->where('publish_at', '<=', now())->update(['seen_at' => now()]);
    }
}

<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Delivery\ClientReviews;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Portal\SharedProject;
use App\Contracts\Support\ProjectTickets;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Services\PortalGrantEligibility;

final class ActiveLanding implements ClientLanding
{
    public function __construct(private readonly ClientProjects $projects, private readonly ProjectTickets $tickets, private readonly ClientReviews $reviews, private readonly PortalGrantEligibility $eligibility) {}

    public function destination(int $userId): ?string
    {

        return $this->projects($userId)[0]->url ?? null;
    }

    public function projects(int $userId): array
    {
        $result = [];
        $grants = PortalAccess::query()->where('user_id', $userId)->with('organization')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderByDesc('id')->get();
        foreach ($grants->groupBy('organization_id') as $orgId => $group) {
            $allowed = $group->keyBy('project_id');
            $accounts = $this->eligibility->contactAccounts((int) $orgId, array_values($group->map(static fn (PortalAccess $grant): int => $grant->contact_id)->unique()->all()));
            $tickets = $this->tickets->openByProject((int) $orgId, array_values($group->pluck('id')->all()));
            $pending = $this->reviews->decisions((int) $orgId, array_values($group->pluck('project_id')->all()));
            foreach ($this->projects->projects((int) $orgId) as $project) {
                $grant = $allowed->get($project->id);
                if (! $grant instanceof PortalAccess || ! $this->eligibility->allows($grant, $project, $accounts)) {
                    continue;
                }
                $org = $grant->organization;
                $result[] = new SharedProject((string) $project->id, '/portal/'.$org->slug.'/projects/'.$project->id, $org->name, $project->code, $project->name, $project->client, $project->ownerName, $project->stage, $project->due, $project->tasksDone, $project->tasksTotal, count($pending[$project->id] ?? []), $tickets[$project->id] ?? 0, $grant->can_approve, $grant->expires_at?->toIso8601String(), $pending[$project->id] ?? []);
            }
        }

        return $result;
    }
}

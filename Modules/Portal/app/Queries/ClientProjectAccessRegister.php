<?php

namespace Modules\Portal\Queries;

use App\Contracts\Delivery\ClientProjects;
use App\Models\Organization;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Services\PortalGrantEligibility;

final readonly class ClientProjectAccessRegister
{
    public function __construct(private ClientProjects $projects, private PortalGrantEligibility $eligibility) {}

    /** Current project entitlement status and safe labels; never projects from another account or tenant.
     * @return array<string,mixed>
     */
    public function read(Organization $organization, int $client, bool $emailVerified, int $page): array
    {
        $result = PortalAccess::query()->where('organization_id', $organization->id)->where('user_id', $client)
            ->orderByDesc('id')->paginate(20, page: $page);
        $grants = $result->getCollection();
        $projects = $this->projects->sharedProjects($organization->id, array_values($grants->pluck('project_id')->unique()->all()));
        $byId = [];
        $accounts = [];
        foreach ($projects as $project) {
            $byId[$project->id] = $project;
            $accounts[$project->id] = $project->accountId;
        }
        $contacts = $this->eligibility->contactAccounts($organization->id, array_values($grants->pluck('contact_id')->unique()->all()));
        $verified = $this->eligibility->verifiedProjects($organization->id, $accounts);
        $rows = [];
        foreach ($grants as $grant) {
            $project = $byId[$grant->project_id] ?? null;
            $safe = $project !== null && isset($verified[$grant->project_id])
                && ($contacts[$grant->contact_id] ?? null) === $project->accountId;
            $available = $safe && $emailVerified && $this->eligibility->allows($grant, $project, $contacts, $verified);
            $state = match (true) {
                $grant->revoked_at !== null => 'revoked',
                $grant->expires_at !== null && ! $grant->expires_at->isFuture() => 'expired',
                $available => 'available',
                default => 'unavailable',
            };
            $rows[] = [
                'id' => $grant->id, 'name' => $safe ? $project->name : null,
                'state' => $state, 'canApprove' => $available && $grant->can_approve,
                'expiresAt' => $grant->expires_at?->toIso8601String(),
            ];
        }

        return ['rows' => $rows, 'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage()];
    }
}

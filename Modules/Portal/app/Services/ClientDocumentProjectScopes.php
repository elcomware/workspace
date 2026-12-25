<?php

namespace Modules\Portal\Services;

use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Models\User;

final readonly class ClientDocumentProjectScopes
{
    public function __construct(private PortalGrantEligibility $eligibility, private ClientProjects $projects) {}

    /** @return list<ClientDocumentProjectScope> */
    public function forUser(User $viewer): array
    {
        if (! $viewer->hasVerifiedEmail()) {
            return [];
        }
        $scopes = [];
        foreach ($this->eligibility->currentProjects($viewer->id, $this->projects) as $orgId => $eligible) {
            foreach ($eligible as [$project, $grant]) {
                $scopes[] = new ClientDocumentProjectScope($orgId, $project->id, $project->accountId, '/portal/'.$grant->organization->slug.'/projects/'.$project->id, $project->name);
            }
        }

        return $scopes;
    }
}

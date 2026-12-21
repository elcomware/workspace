<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Portal\PortalGrants;
use Modules\Portal\Models\PortalAccess;

/** Portal's implementation of the core portal grants lookup. */
final class PortalAccessGrants implements PortalGrants
{
    public function grantsProject(int $organizationId, int $projectId, int $accessId): bool
    {
        return PortalAccess::query()
            ->where('organization_id', $organizationId)
            ->where('project_id', $projectId)
            ->whereKey($accessId)
            ->exists();
    }

    public function activeClients(int $organizationId): array
    {
        $clients = [];
        $grants = PortalAccess::query()
            ->where('organization_id', $organizationId)
            ->with('user')
            ->orderBy('id')
            ->get();
        foreach ($grants as $grant) {
            if ($grant->isActive()) {
                $clients[$grant->project_id][] = $grant->user->name;
            }
        }

        return $clients;
    }
}

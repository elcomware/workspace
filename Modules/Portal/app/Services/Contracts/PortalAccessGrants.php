<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Portal\PortalGrants;
use Illuminate\Support\Facades\DB;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Models\PortalInvitation;

/** Portal's implementation of the core portal grants lookup. */
final class PortalAccessGrants implements PortalGrants
{
    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool
    {
        // Revoked, expired and accepted records remain evidence of a client context.
        return ! PortalAccess::query()->where('organization_id', $organizationId)->where('project_id', $projectId)->exists()
            && ! PortalInvitation::query()->where('organization_id', $organizationId)->where('project_id', $projectId)->exists()
            && ! DB::table('portal_project_branding')->where('organization_id', $organizationId)->where('project_id', $projectId)->exists();
    }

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

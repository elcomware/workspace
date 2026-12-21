<?php

namespace App\Contracts\Portal;

final class NullPortalGrants implements PortalGrants
{
    public function grantsProject(int $organizationId, int $projectId, int $accessId): bool
    {
        return false;
    }

    public function activeClients(int $organizationId): array
    {
        return [];
    }
}

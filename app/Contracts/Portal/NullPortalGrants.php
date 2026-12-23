<?php

namespace App\Contracts\Portal;

final class NullPortalGrants implements PortalGrants
{
    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool
    {
        // An unavailable module is not proof that its historical records are absent.
        return false;
    }

    public function grantsProject(int $organizationId, int $projectId, int $accessId): bool
    {
        return false;
    }

    public function activeClients(int $organizationId): array
    {
        return [];
    }
}

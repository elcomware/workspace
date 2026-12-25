<?php

namespace App\Contracts\Media;

final class NullMediaSpaces implements MediaSpaces
{
    public function ensureSpace(int $organizationId, int $ownerMemberId, MediaSpaceDefinition $definition, bool $requireNew = false): int
    {
        return 0;
    }

    public function syncOrganizationSpaces(int $organizationId, int $ownerMemberId): array
    {
        return [];
    }

    public function listForOrganization(int $organizationId): array
    {
        return [];
    }

    public function findForOrganization(int $organizationId, string $key): ?MediaSpaceSummary
    {
        return null;
    }

    public function documentSpace(int $organizationId, ?int $projectId): string
    {
        return 'shared';
    }
}

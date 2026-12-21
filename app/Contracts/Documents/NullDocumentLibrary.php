<?php

namespace App\Contracts\Documents;

use App\Models\Membership;
use App\Models\Organization;

final class NullDocumentLibrary implements DocumentLibrary
{
    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int
    {
        return 0;
    }

    public function hasVersion(int $organizationId, int $versionId): bool
    {
        return false;
    }

    public function versions(int $organizationId, array $versionIds): array
    {
        return [];
    }

    public function recentVersions(int $organizationId, int $limit = 50): array
    {
        return [];
    }
}

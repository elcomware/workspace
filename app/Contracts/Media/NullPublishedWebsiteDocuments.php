<?php

namespace App\Contracts\Media;

use App\Models\User;

final class NullPublishedWebsiteDocuments implements PublishedWebsiteDocuments
{
    public function choices(User $actor, int $organizationId): array
    {
        return [];
    }

    public function read(User $actor, int $organizationId, int $versionId): ?PublishedWebsiteDocument
    {
        return null;
    }
}

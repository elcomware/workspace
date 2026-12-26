<?php

namespace App\Contracts\Media;

final class NullPublishedWebsiteImages implements PublishedWebsiteImages
{
    public function find(int $organizationId, array $versionIds): array
    {
        return [];
    }
}

<?php

namespace App\Contracts\Publishing;

final class NullPublishedMenuIcons implements PublishedMenuIcons
{
    public function forSite(int $organizationId): array
    {
        return [];
    }
}

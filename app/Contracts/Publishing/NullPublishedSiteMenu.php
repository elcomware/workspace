<?php

namespace App\Contracts\Publishing;

final class NullPublishedSiteMenu implements PublishedSiteMenu
{
    public function forSite(int $organizationId, string $organizationSlug, string $language): ?array
    {
        return null;
    }
}

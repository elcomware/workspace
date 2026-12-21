<?php

namespace App\Contracts\Publishing;

final class NullSiteContent implements SiteContent
{
    public function sites(int $organizationId): array
    {
        return [];
    }

    public function questions(int $organizationId): array
    {
        return [];
    }

    public function contentItems(int $organizationId): array
    {
        return [];
    }
}

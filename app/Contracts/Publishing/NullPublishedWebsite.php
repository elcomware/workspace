<?php

namespace App\Contracts\Publishing;

final class NullPublishedWebsite implements PublishedWebsite
{
    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array
    {
        return [];
    }

    public function sitemapPages(int $organizationId): array
    {
        return [];
    }

    public function homeLocales(int $organizationId, string $organizationSlug): array
    {
        return [];
    }

    public function page(int $organizationId, string $lang, string $slug): ?PublishedPage
    {
        return null;
    }
}

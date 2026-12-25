<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedWebsite::class)]
interface PublishedWebsite
{
    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array;

    /** @return list<array{slug: string, language: string}> Published, enabled canonical custom routes. */
    public function sitemapPages(int $organizationId): array;

    /** @return list<PublishedHomeLocale> Enabled published home routes, the site default first. */
    public function homeLocales(int $organizationId, string $organizationSlug): array;

    /** An empty slug selects the published homepage layout. */
    public function page(int $organizationId, string $lang, string $slug): ?PublishedPage;
}

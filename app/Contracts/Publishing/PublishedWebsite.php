<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedWebsite::class)]
interface PublishedWebsite
{
    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array;

    /** An empty slug selects the published homepage layout. */
    public function page(int $organizationId, string $lang, string $slug): ?PublishedPage;
}

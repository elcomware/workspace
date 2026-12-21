<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedMenuIcons::class)]
interface PublishedMenuIcons
{
    /** @return array<string, string> Public image URLs by navigation key. */
    public function forSite(int $organizationId): array;
}

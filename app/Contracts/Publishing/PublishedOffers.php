<?php

namespace App\Contracts\Publishing;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedOffers::class)]
interface PublishedOffers
{
    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array;
}

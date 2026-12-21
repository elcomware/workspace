<?php

namespace App\Contracts\Publishing;

final class NullPublishedOffers implements PublishedOffers
{
    /** @return list<PublishedEntry> */
    public function entries(int $organizationId): array
    {
        return [];
    }
}

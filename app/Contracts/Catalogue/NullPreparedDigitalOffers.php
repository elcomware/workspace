<?php

namespace App\Contracts\Catalogue;

final class NullPreparedDigitalOffers implements PreparedDigitalOffers
{
    public function reviewCandidate(int $organizationId, string $publicCode, string $on): bool
    {
        return false;
    }

    public function findCurrent(int $organizationId, string $publicCode, string $on): ?PreparedDigitalOffer
    {
        return null;
    }

    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return null;
    }

    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return null;
    }
}

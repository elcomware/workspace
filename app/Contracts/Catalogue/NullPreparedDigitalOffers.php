<?php

namespace App\Contracts\Catalogue;

final class NullPreparedDigitalOffers implements PreparedDigitalOffers
{
    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return null;
    }

    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return null;
    }
}

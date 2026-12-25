<?php

namespace App\Contracts\Catalogue;

final class NullPreparedDigitalOffers implements PreparedDigitalOffers
{
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer
    {
        return null;
    }
}

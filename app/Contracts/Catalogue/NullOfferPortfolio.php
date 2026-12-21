<?php

namespace App\Contracts\Catalogue;

final class NullOfferPortfolio implements OfferPortfolio
{
    public function activeOffers(int $organizationId): array
    {
        return [];
    }
}

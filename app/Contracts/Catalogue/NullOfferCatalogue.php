<?php

namespace App\Contracts\Catalogue;

final class NullOfferCatalogue implements OfferCatalogue
{
    public function activeOffers(int $organizationId): array
    {
        return [];
    }

    public function find(int $organizationId, int $offerId): ?CatalogueOffer
    {
        return null;
    }

    public function currentPrice(int $organizationId, int $offerId, string $currency): ?string
    {
        return null;
    }
}

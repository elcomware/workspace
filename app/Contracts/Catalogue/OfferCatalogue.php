<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

/**
 * Active catalogue offers with their current price, for quoting.
 * Implemented by the Catalogue module.
 */
#[Bind(NullOfferCatalogue::class)]
interface OfferCatalogue
{
    /** @return list<CatalogueOffer> Active offers sorted by name, priced as of today. */
    public function activeOffers(int $organizationId): array;

    /** Any offer of the organisation (active or not), priced as of today. */
    public function find(int $organizationId, int $offerId): ?CatalogueOffer;

    /** Decimal amount of the offer's price in this currency in effect today, or null when none is. */
    public function currentPrice(int $organizationId, int $offerId, string $currency): ?string;
}

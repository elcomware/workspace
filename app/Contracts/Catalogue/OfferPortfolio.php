<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

/**
 * The offers an organisation sells, with their service group.
 * Implemented by the Catalogue module.
 */
#[Bind(NullOfferPortfolio::class)]
interface OfferPortfolio
{
    /** @return list<OfferSummary> active offers, ordered by service group then name */
    public function activeOffers(int $organizationId): array;
}

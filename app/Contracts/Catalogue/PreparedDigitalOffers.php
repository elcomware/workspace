<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPreparedDigitalOffers::class)]
interface PreparedDigitalOffers
{
    /** Server-only prepared terms; never an availability, payment or entitlement check. */
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer;

    /** Inside a caller transaction, lock current offer and seller and re-check current preparation. */
    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer;
}

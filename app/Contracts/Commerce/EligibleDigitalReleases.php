<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullEligibleDigitalReleases::class)]
interface EligibleDigitalReleases
{
    /** The caller has already authorized the seller/order scope. Never expose this lookup as a public API. */
    public function find(int $organizationId, int $releaseId): ?DigitalRelease;
}

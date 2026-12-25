<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullEligibleDigitalReleases::class)]
interface EligibleDigitalReleases
{
    /** The caller has already authorized the seller/order scope. Never expose this lookup as a public API. */
    public function find(int $organizationId, int $releaseId): ?DigitalRelease;

    /** Current exact database eligibility only. No object-store exists/size/read calls; never availability or delivery proof. */
    public function findDatabaseMetadata(int $organizationId, int $releaseId): ?DigitalRelease;

    /** Full stored byte integrity check for queued preparation. Not a buyer entitlement or download. */
    public function verifyStoredBytes(int $organizationId, int $releaseId): ?DigitalRelease;
}

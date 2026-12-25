<?php

namespace App\Contracts\Commerce;

final class NullEligibleDigitalReleases implements EligibleDigitalReleases
{
    public function find(int $organizationId, int $releaseId): ?DigitalRelease
    {
        return null;
    }
}

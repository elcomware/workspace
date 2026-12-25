<?php

namespace App\Contracts\Commerce;

final class NullEligibleDigitalReleases implements EligibleDigitalReleases
{
    public function findDatabaseMetadata(int $organizationId, int $releaseId): ?DigitalRelease
    {
        return null;
    }

    public function verifyStoredBytes(int $organizationId, int $releaseId): ?DigitalRelease
    {
        return null;
    }

    public function find(int $organizationId, int $releaseId): ?DigitalRelease
    {
        return null;
    }
}

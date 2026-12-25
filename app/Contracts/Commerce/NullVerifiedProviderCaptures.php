<?php

namespace App\Contracts\Commerce;

final class NullVerifiedProviderCaptures implements VerifiedProviderCaptures
{
    public function find(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
    {
        return null;
    }

    public function lock(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof
    {
        return null;
    }
}

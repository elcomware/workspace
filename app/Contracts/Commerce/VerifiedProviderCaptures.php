<?php

namespace App\Contracts\Commerce;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullVerifiedProviderCaptures::class)]
interface VerifiedProviderCaptures
{
    /** Exact internal durable completed observation; null is unavailable, never a paid status shortcut. */
    public function find(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof;

    /** Caller-owned PostgreSQL transaction, organization-first; preserve actual funds evidence independently of subsequent access revocation. */
    public function lock(int $organizationId, int $observationId): ?VerifiedProviderCaptureProof;
}

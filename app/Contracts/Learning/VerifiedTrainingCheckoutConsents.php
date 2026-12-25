<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullVerifiedTrainingCheckoutConsents::class)]
interface VerifiedTrainingCheckoutConsents
{
    /** Caller-owned transaction; only the current authenticated buyer's accepted and still-current consent. */
    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedTrainingCheckoutConsent;
}

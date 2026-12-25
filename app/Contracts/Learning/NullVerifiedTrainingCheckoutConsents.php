<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;

final class NullVerifiedTrainingCheckoutConsents implements VerifiedTrainingCheckoutConsents
{
    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedTrainingCheckoutConsent
    {
        return null;
    }
}

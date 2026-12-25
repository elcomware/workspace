<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullVerifiedCommerceIntents implements VerifiedCommerceIntents
{
    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedCommerceIntent
    {
        return null;
    }

    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $snapshotDigest): bool
    {
        return false;
    }
}

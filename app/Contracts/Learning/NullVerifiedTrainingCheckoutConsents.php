<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;

final class NullVerifiedTrainingCheckoutConsents implements VerifiedTrainingCheckoutConsents
{
    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $digest): bool
    {
        return false;
    }

    public function consumed(Organization $organization, User $buyer, int $orderId): ?ConsumedTrainingCheckoutConsent
    {
        return null;
    }

    public function consumedForOrders(Organization $organization, User $buyer, array $orderIds): array
    {
        return [];
    }

    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedTrainingCheckoutConsent
    {
        return null;
    }
}

<?php

namespace App\Contracts\Learning;

use App\Contracts\Sales\TrainingOrderReservation;
use App\Models\Organization;
use App\Models\User;

final class NullTrainingCheckoutPortal implements TrainingCheckoutPortal
{
    public function details(Organization $organization, User $buyer, int $orderId): ?array
    {
        return null;
    }

    public function available(Organization $organization, User $buyer, string $key): bool
    {
        return false;
    }

    public function preview(Organization $organization, User $buyer, string $key, string $participantEmail): ?VerifiedTrainingCheckoutConsent
    {
        return null;
    }

    public function accept(Organization $organization, User $buyer, string $key, string $intentId, string $digest): ?TrainingOrderReservation
    {
        return null;
    }
}

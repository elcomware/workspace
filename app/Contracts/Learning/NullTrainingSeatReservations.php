<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;

final class NullTrainingSeatReservations implements TrainingSeatReservations
{
    public function reserveAccepted(Organization $organization, User $buyer, int $orderId, bool $initial = false): ?VerifiedTrainingSeatHold
    {
        return null;
    }
}

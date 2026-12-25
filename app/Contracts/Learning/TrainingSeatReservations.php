<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingSeatReservations::class)]
interface TrainingSeatReservations
{
    /** Caller owns the organization/order transaction. Failure on first allocation must roll the order back. */
    public function reserveAccepted(Organization $organization, User $buyer, int $orderId, bool $initial = false): ?VerifiedTrainingSeatHold;
}

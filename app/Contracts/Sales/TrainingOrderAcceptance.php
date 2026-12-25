<?php

namespace App\Contracts\Sales;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingOrderAcceptance::class)]
interface TrainingOrderAcceptance
{
    /** Authenticated verified buyer. Accept frozen terms and reserve capacity atomically, not payment. */
    public function accept(Organization $organization, User $buyer, string $intentId): ?TrainingOrderReservation;
}

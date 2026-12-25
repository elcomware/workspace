<?php

namespace App\Contracts\Sales;

use App\Models\Organization;
use App\Models\User;

final class NullTrainingOrderAcceptance implements TrainingOrderAcceptance
{
    public function accept(Organization $organization, User $buyer, string $intentId): ?TrainingOrderReservation
    {
        return null;
    }
}

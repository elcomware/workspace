<?php

namespace App\Contracts\Learning;

use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use App\Models\User;

final class NullTrainingCheckoutSeatAuthority implements TrainingCheckoutSeatAuthority
{
    public function lock(Organization $organization, User $buyer, AcceptedOrderSnapshot $order): ?TrainingCheckoutSeatEvidence
    {
        return null;
    }
}

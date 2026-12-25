<?php

namespace App\Contracts\Learning;

use App\Contracts\Sales\AcceptedOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingCheckoutSeatAuthority::class)]
interface TrainingCheckoutSeatAuthority
{
    /** Caller-owned transaction; fresh pre-payment proof, never settlement or a grant. */
    public function lock(Organization $organization, User $buyer, AcceptedOrderSnapshot $order): ?TrainingCheckoutSeatEvidence;
}

<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullPrivateDigitalDeliveryAuthority::class)]
interface PrivateDigitalDeliveryAuthority
{
    /** Fresh current buyer, exact grant and full settlement/restriction authority. Never authorize from a supplied release id. */
    public function current(Organization $organization, User $buyer, int $grantId): ?PrivateDigitalDeliveryWitness;
}

<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullPrivateDigitalDeliveryAuthority implements PrivateDigitalDeliveryAuthority
{
    public function current(Organization $organization, User $buyer, int $grantId): ?PrivateDigitalDeliveryWitness
    {
        return null;
    }
}

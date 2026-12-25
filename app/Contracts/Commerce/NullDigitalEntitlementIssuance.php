<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;

final class NullDigitalEntitlementIssuance implements DigitalEntitlementIssuance
{
    public function issue(Organization $organization, int $orderId): ?DigitalEntitlementGrant
    {
        return null;
    }
}

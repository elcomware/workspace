<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullDigitalEntitlementIssuance::class)]
interface DigitalEntitlementIssuance
{
    /** Internal trusted event only. Revalidates exact current authorities; not a public access grant. */
    public function issue(Organization $organization, int $orderId): ?DigitalEntitlementGrant;
}

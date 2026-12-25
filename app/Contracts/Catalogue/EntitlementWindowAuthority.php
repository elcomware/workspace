<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullEntitlementWindowAuthority::class)]
interface EntitlementWindowAuthority
{
    /** Historical accepted policy only; no inferred lifetime access or retroactive rewriting. */
    public function find(int $organizationId, int $orderId, int $lineId): ?ReviewedEntitlementWindow;
}

<?php

namespace App\Contracts\Catalogue;

final class NullEntitlementWindowAuthority implements EntitlementWindowAuthority
{
    public function find(int $organizationId, int $orderId, int $lineId): ?ReviewedEntitlementWindow
    {
        return null;
    }
}

<?php

namespace App\Contracts\Finance;

final class NullOrderBilling implements OrderBilling
{
    public function find(int $organizationId, int $orderId): ?OrderBillingSnapshot
    {
        return null;
    }

    public function lock(int $organizationId, int $orderId): ?OrderBillingSnapshot
    {
        return null;
    }
}

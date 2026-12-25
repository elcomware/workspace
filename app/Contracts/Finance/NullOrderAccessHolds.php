<?php

namespace App\Contracts\Finance;

final class NullOrderAccessHolds implements OrderAccessHolds
{
    public function active(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot
    {
        return null;
    }

    public function lock(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot
    {
        return null;
    }
}

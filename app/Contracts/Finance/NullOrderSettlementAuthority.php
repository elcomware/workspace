<?php

namespace App\Contracts\Finance;

final class NullOrderSettlementAuthority implements OrderSettlementAuthority
{
    public function find(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot
    {
        return null;
    }

    public function lock(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot
    {
        return null;
    }
}

<?php

namespace App\Contracts\Sales;

final class NullAcceptedOrders implements AcceptedOrders
{
    public function findByReference(int $organizationId, string $reference): ?AcceptedOrderSnapshot
    {
        return null;
    }

    public function find(int $organizationId, int $orderId): ?AcceptedOrderSnapshot
    {
        return null;
    }
}

<?php

namespace App\Contracts\Sales;

final class NullAcceptedOrders implements AcceptedOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedOrderSnapshot
    {
        return null;
    }
}

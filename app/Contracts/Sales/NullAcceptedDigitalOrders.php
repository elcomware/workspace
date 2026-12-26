<?php

namespace App\Contracts\Sales;

final class NullAcceptedDigitalOrders implements AcceptedDigitalOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedDigitalOrderSnapshot
    {
        return null;
    }

    public function findMany(int $organizationId, array $orderIds): array
    {
        return [];
    }
}

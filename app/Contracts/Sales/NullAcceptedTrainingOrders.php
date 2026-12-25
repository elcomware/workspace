<?php

namespace App\Contracts\Sales;

final class NullAcceptedTrainingOrders implements AcceptedTrainingOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedTrainingOrderSnapshot
    {
        return null;
    }
}

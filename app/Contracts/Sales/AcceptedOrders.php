<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedOrders::class)]
interface AcceptedOrders
{
    /** Accepted order snapshot only; caller must authorize its own operation. */
    public function find(int $organizationId, int $orderId): ?AcceptedOrderSnapshot;
}

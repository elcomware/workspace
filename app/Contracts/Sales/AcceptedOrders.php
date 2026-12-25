<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedOrders::class)]
interface AcceptedOrders
{
    /** Accepted order snapshot only; caller must authorize its own operation. */
    public function find(int $organizationId, int $orderId): ?AcceptedOrderSnapshot;

    /** Internal exact reference lookup; caller must independently authorize the buyer. */
    public function findByReference(int $organizationId, string $reference): ?AcceptedOrderSnapshot;
}

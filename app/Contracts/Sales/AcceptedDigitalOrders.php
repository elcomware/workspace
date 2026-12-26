<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedDigitalOrders::class)]
interface AcceptedDigitalOrders
{
    /** Internal immutable commercial evidence, not buyer authorization or verified payment. */
    public function find(int $organizationId, int $orderId): ?AcceptedDigitalOrderSnapshot;

    /** @param list<int> $orderIds
     * @return array<int,AcceptedDigitalOrderSnapshot> Bounded internal order metadata, indexed by order ID.
     */
    public function findMany(int $organizationId, array $orderIds): array;
}

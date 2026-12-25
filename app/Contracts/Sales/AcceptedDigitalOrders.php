<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedDigitalOrders::class)]
interface AcceptedDigitalOrders
{
    /** Internal immutable commercial evidence, not buyer authorization or verified payment. */
    public function find(int $organizationId, int $orderId): ?AcceptedDigitalOrderSnapshot;
}

<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedTrainingOrders::class)]
interface AcceptedTrainingOrders
{
    public function find(int $organizationId, int $orderId): ?AcceptedTrainingOrderSnapshot;
}

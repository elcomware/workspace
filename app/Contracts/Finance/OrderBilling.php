<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullOrderBilling::class)]
interface OrderBilling
{
    /** Exact order billing only; caller must authorize its own use. Null is unavailable, not unpaid. */
    public function find(int $organizationId, int $orderId): ?OrderBillingSnapshot;

    /** Requires a caller-owned transaction. Keeps the organization, binding and invoice locked until commit. */
    public function lock(int $organizationId, int $orderId): ?OrderBillingSnapshot;
}

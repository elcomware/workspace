<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullOrderAccessHolds::class)]
interface OrderAccessHolds
{
    /** Internal scoped read; caller authorizes its own use. Known zero holds is distinct from unavailable, not payment or access authorization. */
    public function active(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot;

    /** Caller-owned transaction, same seller organization lock as the review decisions. */
    public function lock(int $organizationId, int $orderId): ?OrderAccessHoldSnapshot;
}

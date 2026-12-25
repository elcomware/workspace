<?php

namespace App\Contracts\Finance;

/** Separate dispute restriction facts, not a verified financial effect. */
final readonly class OrderAccessHoldSnapshot
{
    public function __construct(public int $organizationId, public int $orderId, public int $lineId, public int $activeCount, public int $revision) {}
}

<?php

namespace App\Contracts\Commerce;

/** Verified identity for one accepted seller order; not settlement, purchase or a download grant. */
final readonly class VerifiedBuyerOrder
{
    public function __construct(public int $organizationId, public int $orderId, public int $lineId, public int $accountId, public int $bindingId, public int $userId) {}
}

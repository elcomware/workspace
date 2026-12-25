<?php

namespace App\Contracts\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;

/** Internal issued grant identity only. Not authorization to use, download or generate. */
final readonly class DigitalEntitlementGrant
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $buyerUserId,
        public int $generation,
        public FulfilmentKind $fulfilment,
        public string $startsAt,
        public ?string $expiresAt,
    ) {}
}

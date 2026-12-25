<?php

namespace App\Contracts\Sales;

/** Small, presentation-only record. Never an authorization, invoice or settlement witness. */
final readonly class AcceptedOrderChoice
{
    public function __construct(
        public int $id,
        public string $reference,
        public string $accountName,
        public string $currency,
        public int $minorUnits,
        public string $total,
    ) {}
}

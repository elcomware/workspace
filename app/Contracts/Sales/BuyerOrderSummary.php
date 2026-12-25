<?php

namespace App\Contracts\Sales;

/** Buyer-facing commercial metadata only. No settlement or entitlement assertion. */
final readonly class BuyerOrderSummary
{
    public function __construct(
        public string $reference,
        public string $titleEn,
        public string $titleFr,
        public string $fulfilment,
        public string $acceptedOn,
        public string $currency,
        public int $minorUnits,
        public string $total,
        public ?string $offerCode = null,
    ) {}
}

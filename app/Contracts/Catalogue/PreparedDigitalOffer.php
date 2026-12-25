<?php

namespace App\Contracts\Catalogue;

use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;

/** Commercial terms are prepared, not available to buy. No payment or access authority. */
final readonly class PreparedDigitalOffer
{
    public function __construct(
        public PurchaseSnapshot $purchase,
        public ?DigitalRelease $release,
        public ?DigitalCapability $capability,
        public ?int $durationDays,
        public ?string $outputFormat,
        public ?int $generationQuota,
    ) {}
}

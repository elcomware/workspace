<?php

namespace App\Contracts\Sales;

use App\Contracts\Catalogue\DigitalAccessWindow;
use App\Contracts\Commerce\DigitalCapability;
use App\Contracts\Commerce\DigitalRelease;

/** Exact accepted digital line on the same canonical Sales order, never payment or access authority. */
final readonly class AcceptedDigitalOrderSnapshot
{
    public function __construct(
        public AcceptedOrderSnapshot $order,
        public int $buyerUserId,
        public string $intentId,
        public string $snapshotDigest,
        public ?DigitalRelease $release,
        public ?DigitalCapability $capability,
        public ?int $durationDays,
        public ?string $outputFormat,
        public ?int $generationQuota,
        public ?DigitalAccessWindow $accessWindow = null,
    ) {}
}

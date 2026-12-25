<?php

namespace App\Contracts\Catalogue;

/** Independently reviewed immutable window policy bound to the exact accepted line, not a price or payment. */
final readonly class ReviewedEntitlementWindow
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $purchasePolicyId,
        public string $snapshotDigest,
        public string $policyVersion,
        public string $policyDigest,
        public string $startBasis,
        public ?int $durationDays,
        public bool $nonExpiring,
    ) {}
}

<?php

namespace App\Contracts\Commerce;

use JsonSerializable;

/** Private server-only buyer acceptance, not an order, permission or payment. Never return as HTTP data. */
final readonly class VerifiedCommerceIntent implements JsonSerializable
{
    public function __construct(
        public string $intentId,
        public int $organizationId,
        public int $buyerUserId,
        #[\SensitiveParameter] public string $emailFingerprint,
        public string $offerCode,
        public int $purchasePolicyId,
        public string $publicationHash,
        public int $sellerId,
        public string $currency,
        public int $minorUnits,
        public string $total,
        public string $snapshotDigest,
        public string $acceptedAt,
        public string $expiresAt,
        public ?int $consumedOrderId,
    ) {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}

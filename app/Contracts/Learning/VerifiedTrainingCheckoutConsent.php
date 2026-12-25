<?php

namespace App\Contracts\Learning;

use App\Contracts\Catalogue\PurchaseSnapshot;
use JsonSerializable;
use LogicException;

/** Private server-side commercial consent, not a seat, order, payment or grant. */
final readonly class VerifiedTrainingCheckoutConsent implements JsonSerializable
{
    public function __construct(
        public string $intentId,
        public int $organizationId,
        public int $buyerUserId,
        public int $offeringId,
        public int $releaseId,
        public int $courseNodeId,
        public int $paidPolicyId,
        #[\SensitiveParameter] public string $buyerFingerprint,
        #[\SensitiveParameter] public string $participantFingerprint,
        public PurchaseSnapshot $purchase,
        public string $digest,
        public ?string $acceptedAt,
        public string $expiresAt,
    ) {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Training consent proof cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Training consent proof cannot be serialized.');
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}

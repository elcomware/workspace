<?php

namespace App\Contracts\Learning;

use JsonSerializable;
use LogicException;

/** Immutable exact consumed consent lineage. Does not constitute payment or active course access. */
final readonly class ConsumedTrainingCheckoutConsent implements JsonSerializable
{
    public function __construct(
        public string $intentId,
        public int $organizationId,
        public int $buyerUserId,
        public int $offeringId,
        public int $releaseId,
        public int $courseNodeId,
        public int $paidPolicyId,
        public int $orderId,
        public string $digest,
        #[\SensitiveParameter] public string $buyerFingerprint,
        #[\SensitiveParameter] public string $participantFingerprint,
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

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Consumed training consent cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Consumed training consent cannot be serialized.');
    }
}

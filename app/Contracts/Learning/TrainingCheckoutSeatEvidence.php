<?php

namespace App\Contracts\Learning;

use JsonSerializable;
use LogicException;

/** Private purpose-specific checkout evidence. No claim token or participant identity. */
final readonly class TrainingCheckoutSeatEvidence implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $offeringId,
        public int $releaseId,
        public int $courseNodeId,
        public string $expiresAt,
        public string $digest,
        public string $consentDigest,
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
        throw new LogicException('Training checkout evidence cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Training checkout evidence cannot be serialized.');
    }
}

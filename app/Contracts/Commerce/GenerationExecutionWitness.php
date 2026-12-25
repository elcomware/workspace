<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Current running execution pin, private and nonserializable; no raw payload. */
final readonly class GenerationExecutionWitness implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $buyerUserId,
        public int $orderId,
        public int $lineId,
        public int $grantId,
        public int $reservationId,
        public string $executionId,
        public string $payloadId,
        public string $payloadDigest,
        public string $snapshotDigest,
        public string $capabilityKey,
        public string $capabilityVersion,
        public string $format,
        public string $expiresAt,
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

    /** @return never */
    public function __serialize(): array
    {
        throw new LogicException('Generation execution witnesses cannot be serialized.');
    }
}

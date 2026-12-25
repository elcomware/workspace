<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Private immediate input-admission witness; the reservation rechecks actual authority. */
final readonly class GenerationGrantWitness implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $buyerUserId,
        public int $orderId,
        public int $lineId,
        public int $grantId,
        public string $capabilityKey,
        public string $capabilityVersion,
        public string $format,
        public int $quota,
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
        throw new LogicException('Private grant witness cannot be serialized.');
    }
}

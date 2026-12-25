<?php

namespace App\Contracts\Sales;

use JsonSerializable;
use LogicException;

/** Private exact accepted training-order witness. No payment or seat authority. */
final readonly class AcceptedTrainingOrderSnapshot implements JsonSerializable
{
    public function __construct(public AcceptedOrderSnapshot $order, public int $buyerUserId, public string $intentId, public string $digest, #[\SensitiveParameter] public string $buyerFingerprint) {}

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
        throw new LogicException('Training order witness cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Training order witness cannot be serialized.');
    }
}

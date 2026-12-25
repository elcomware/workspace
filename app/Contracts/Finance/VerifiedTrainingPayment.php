<?php

namespace App\Contracts\Finance;

use JsonSerializable;
use LogicException;

/** Private verified settlement and original native-seat dispatch lineage. */
final readonly class VerifiedTrainingPayment implements JsonSerializable
{
    public function __construct(public VerifiedOrderSettlementSnapshot $settlement, public string $consentDigest, public string $seatDigest) {}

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
        throw new LogicException('Training payment evidence cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('Training payment evidence cannot be serialized.');
    }
}

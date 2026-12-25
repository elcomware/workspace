<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Internal origin-aware exact buyer proof; never payment, fulfillment or an HTTP projection. */
final readonly class CheckoutBuyerWitness implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $accountId,
        public int $buyerUserId,
        public string $origin,
        public string $proofKind,
        #[\SensitiveParameter] public string $proofReference,
    ) {}

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Checkout buyer witness cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Checkout buyer witness cannot be serialized.');
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}

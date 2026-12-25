<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Durable authoritative completed provider observation, never Finance settlement, payout or grant. */
final readonly class VerifiedProviderCaptureProof implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $orderId,
        public int $lineId,
        public int $invoiceId,
        public int $sellerId,
        public int $accountId,
        public int $reservationId,
        public int $claimId,
        public int $preflightId,
        public int $sessionId,
        public int $observationId,
        #[\SensitiveParameter] public CheckoutContext $context,
        #[\SensitiveParameter] public string $captureIdentityDigest,
        public int $amountMinor,
        public int $minorUnits,
        public string $currency,
        public string $possibleCaptureFrom,
        public string $observedAt,
        public ?string $providerCapturedAt,
        public string $timingBasis,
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
        throw new LogicException('Provider capture proof must not be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Provider capture proof must not be serialized.');
    }
}

<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use JsonSerializable;
use LogicException;

/** Scoped internal read of an exact stored session. No URL, no current buyer access assertion and no payment. */
final readonly class CheckoutConfirmationAttempt implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $reservationId,
        public int $claimId,
        public int $preflightId,
        public int $sessionId,
        public int $orderId,
        public int $lineId,
        public int $invoiceId,
        public int $sellerId,
        public int $accountId,
        public int $minorUnits,
        public string $possibleCaptureFrom,
        #[\SensitiveParameter] public CheckoutIdentity $identity,
        #[\SensitiveParameter] public CheckoutRequest $request,
        #[\SensitiveParameter] public string $lookupDigest,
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
        throw new LogicException('Checkout confirmation identity cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Checkout confirmation identity cannot be serialized.');
    }
}

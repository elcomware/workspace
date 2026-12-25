<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\CheckoutRequest;
use JsonSerializable;
use LogicException;

/** One fresh in-process permit after committed claim. Never serialize, replay or expose it. */
final readonly class CheckoutDispatchPermit implements JsonSerializable
{
    public function __construct(
        public int $organizationId,
        public int $reservationId,
        public int $claimId,
        public int $preflightId,
        #[\SensitiveParameter] public CheckoutRequest $request,
        #[\SensitiveParameter] public CheckoutContext $context,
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
        throw new LogicException('Dispatch permit cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Dispatch permit cannot be serialized.');
    }
}

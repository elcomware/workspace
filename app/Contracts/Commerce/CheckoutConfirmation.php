<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Exact provider-checked response, not settlement. An absent provider capture time must remain absent. */
final readonly class CheckoutConfirmation implements JsonSerializable
{
    public function __construct(
        public CheckoutStatus $status,
        #[\SensitiveParameter] public CheckoutIdentity $identity,
        public string $reference,
        public int $amountMinor,
        public string $currency,
        public ?string $captureSourceKind,
        #[\SensitiveParameter] public ?string $captureReference,
        public ?string $providerCapturedAt,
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
        throw new LogicException('Provider confirmation cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Provider confirmation cannot be serialized.');
    }
}

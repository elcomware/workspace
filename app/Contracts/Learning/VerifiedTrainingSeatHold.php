<?php

namespace App\Contracts\Learning;

use JsonSerializable;
use LogicException;

/** One buyer-bound reservation witness, not a payment or course grant. */
final readonly class VerifiedTrainingSeatHold implements JsonSerializable
{
    public function __construct(public string $reference, public string $state, #[\SensitiveParameter] public ?string $claimToken, public ?string $expiresAt) {}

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
        throw new LogicException('Private training reservation cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Private training reservation cannot be serialized.');
    }
}

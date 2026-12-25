<?php

namespace App\Contracts\Commerce;

use JsonSerializable;
use LogicException;

/** Sensitive one-response redirect; never serialize into browser props, logs or jobs. */
final readonly class BuyerCheckoutDestination implements JsonSerializable
{
    public function __construct(#[\SensitiveParameter] private string $destination) {}

    public function url(): string
    {
        return $this->destination;
    }

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Protected checkout destination cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Protected checkout destination cannot be serialized.');
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}

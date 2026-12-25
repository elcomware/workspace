<?php

namespace Modules\Portal\Services\Commerce;

use JsonSerializable;

/** Server-session handoff only. Not login, registration, purchase consent or an order. */
final readonly class VerifiedGuestProof implements JsonSerializable
{
    public function __construct(public string $challengeId, public string $expiresAt, #[\SensitiveParameter] private string $secret) {}

    public function sessionSecret(): string
    {
        return $this->secret;
    }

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
}

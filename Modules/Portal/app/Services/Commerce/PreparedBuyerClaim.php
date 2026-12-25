<?php

namespace Modules\Portal\Services\Commerce;

/** Private handoff for a future encrypted after-commit notification. Never return from an HTTP controller. */
final readonly class PreparedBuyerClaim
{
    public function __construct(public int $id, #[\SensitiveParameter] private string $secret, public string $expiresAt) {}

    public function token(): string
    {
        return $this->secret;
    }

    /** @return array{id:int,expiresAt:string} */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'expiresAt' => $this->expiresAt];
    }
}

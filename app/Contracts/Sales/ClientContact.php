<?php

namespace App\Contracts\Sales;

/**
 * A person at a client account, as other modules may see them.
 */
final readonly class ClientContact
{
    public function __construct(
        public int $id,
        public int $accountId,
        public string $name,
        public ?string $email = null,
    ) {}
}

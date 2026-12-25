<?php

namespace Modules\Portal\Services\Commerce;

use JsonSerializable;

final readonly class GuestCustomerRegistration implements JsonSerializable
{
    public function __construct(public string $outcome, public ?int $createdUserId) {}

    /** @return array<string,never> */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array<string,never> */
    public function __debugInfo(): array
    {
        return [];
    }
}

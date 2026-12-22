<?php

namespace App\Contracts\Sales;

final class NullClientAccounts implements ClientAccounts
{
    public function names(int $organizationId): array
    {
        return [];
    }

    public function exists(int $organizationId, int $accountId): bool
    {
        return false;
    }

    public function shortCode(int $organizationId, int $accountId): ?string
    {
        return null;
    }
}

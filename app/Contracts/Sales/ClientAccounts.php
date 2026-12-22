<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * Client and supplier accounts (organisations the studio trades with), by id
 * and name, for invoices, purchase orders and payments.
 * Implemented by the Sales module.
 */
#[Bind(NullClientAccounts::class)]
interface ClientAccounts
{
    /** @return array<int, string> Account name keyed by id, sorted by name. */
    public function names(int $organizationId): array;

    public function exists(int $organizationId, int $accountId): bool;

    /** Stored client short code, without generating a replacement. */
    public function shortCode(int $organizationId, int $accountId): ?string;
}

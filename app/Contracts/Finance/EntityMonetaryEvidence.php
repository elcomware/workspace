<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

/** Finance owns which scoped records carry a legal entity's functional currency. */
#[Bind(NullEntityMonetaryEvidence::class)]
interface EntityMonetaryEvidence
{
    public function exists(int $organizationId, int $entityId): bool;

    public function hasCurrencyMismatch(int $organizationId, int $entityId, string $currency): bool;
}

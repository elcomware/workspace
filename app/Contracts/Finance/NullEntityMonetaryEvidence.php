<?php

namespace App\Contracts\Finance;

final class NullEntityMonetaryEvidence implements EntityMonetaryEvidence
{
    public function exists(int $organizationId, int $entityId): bool
    {
        return false;
    }

    public function hasCurrencyMismatch(int $organizationId, int $entityId, string $currency): bool
    {
        return false;
    }
}

<?php

namespace App\Contracts\Jurisdictions;

final class NullJurisdictionPacks implements JurisdictionPacks
{
    public function countries(): array
    {
        return [];
    }

    public function find(string $code): ?PackSummary
    {
        return null;
    }

    public function chain(string $code): array
    {
        return [];
    }

    public function accounts(string $code): array
    {
        return [];
    }

    public function taxRates(string $code, string $onDate): array
    {
        return [];
    }
}

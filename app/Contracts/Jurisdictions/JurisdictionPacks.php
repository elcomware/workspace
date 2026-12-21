<?php

namespace App\Contracts\Jurisdictions;

use Illuminate\Container\Attributes\Bind;

/**
 * Country, framework and zone packs with their accounts and dated tax rules.
 * Implemented by the Jurisdictions module.
 */
#[Bind(NullJurisdictionPacks::class)]
interface JurisdictionPacks
{
    /** @return list<PackSummary> */
    public function countries(): array;

    public function find(string $code): ?PackSummary;

    /** @return list<PackSummary> */
    public function chain(string $code): array;

    /** @return list<PackAccount> */
    public function accounts(string $code): array;

    /** @return list<TaxRate> */
    public function taxRates(string $code, string $onDate): array;
}

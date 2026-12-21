<?php

namespace App\Contracts\Jurisdictions;

/**
 * A dated tax rate valid in a jurisdiction pack.
 */
final readonly class TaxRate
{
    public function __construct(
        public string $code,
        public string $name,
        public string $kind,
        public ?string $rate,
        public ?string $effectiveFrom,
    ) {}
}

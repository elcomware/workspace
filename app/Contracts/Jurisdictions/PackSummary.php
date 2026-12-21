<?php

namespace App\Contracts\Jurisdictions;

/**
 * One jurisdiction pack in the framework → zone → country tree.
 */
final readonly class PackSummary
{
    public function __construct(
        public string $code,
        public string $kind,
        public ?string $parentCode,
        public string $name,
        public ?string $country,
        public ?string $currency,
        public string $framework,
        public string $status,
        public bool $verified,
    ) {}
}

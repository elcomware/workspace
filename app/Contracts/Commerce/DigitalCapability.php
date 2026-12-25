<?php

namespace App\Contracts\Commerce;

use App\Contracts\Catalogue\FulfilmentKind;

/** Registered versioned fulfilment, not a license grant or permission. */
final readonly class DigitalCapability
{
    /** @param list<string> $formats */
    public function __construct(
        public FulfilmentKind $kind,
        public string $key,
        public string $version,
        public string $label,
        public ?int $maxDurationDays,
        public array $formats,
    ) {}
}

<?php

namespace App\Support;

/** A read of one actual immutable estimate configuration version. */
final readonly class FinancialConfigurationVersion
{
    /** @param array<string, string> $parameters */
    public function __construct(
        public int $authorId,
        public string $provenance,
        public string $sourceReference,
        public string $effectiveFrom,
        public ?string $effectiveTo,
        public array $parameters,
    ) {}
}

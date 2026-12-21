<?php

namespace App\Support\Numbering;

/** One stored numbering rule, as the service reads it. */
final readonly class NumberingScheme
{
    public function __construct(
        public int $id,
        public string $pattern,
        public string $reset,
        public int $startAt,
        public ?int $legalEntityId,
        public bool $active,
    ) {}
}

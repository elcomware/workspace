<?php

namespace App\Contracts\Access;

final readonly class LocationSummary
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}

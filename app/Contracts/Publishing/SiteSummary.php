<?php

namespace App\Contracts\Publishing;

final readonly class SiteSummary
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}

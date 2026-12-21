<?php

namespace App\Contracts\Sales;

final readonly class ProposalItem
{
    public function __construct(
        public string $label,
        public float $quantity,
        public float $unitPrice,
    ) {}
}

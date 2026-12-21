<?php

namespace App\Contracts\Sales;

final readonly class QuotedLine
{
    public function __construct(
        public int $year,
        public ?int $offerId,
        public float $value,
        public float $quantity,
        /** Proposal status: shared, accepted, declined… (never draft). */
        public string $status,
        public string $currency,
    ) {}
}

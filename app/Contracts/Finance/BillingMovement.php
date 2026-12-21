<?php

namespace App\Contracts\Finance;

final readonly class BillingMovement
{
    public function __construct(
        /** Y-m-d */
        public string $date,
        /** "invoice" (amount billed) or "receipt" (amount received). */
        public string $kind,
        public ?int $projectId,
        public float $amount,
    ) {}
}

<?php

namespace App\Contracts\Payroll;

final readonly class PayrollPosting
{
    public function __construct(
        public string $id,
        /** Pay month, "Y-m". */
        public string $period,
        public float $net,
        /** Employer cost: gross pay plus employer contributions. */
        public float $cost,
        /** Y-m-d of the finance approval, when recorded. */
        public ?string $approvedOn,
        /** Y-m-d of the payment, when paid. */
        public ?string $paidOn,
        public ?string $reference,
    ) {}
}

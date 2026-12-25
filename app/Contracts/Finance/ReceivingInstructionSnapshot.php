<?php

namespace App\Contracts\Finance;

/** Approved receiving metadata. Never contains the payable destination, routing details or secrets. */
final readonly class ReceivingInstructionSnapshot
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $sellerId,
        public int $bankAccountId,
        public int $version,
        public ReceivingMethod $method,
        public string $region,
        public string $currency,
        public string $payee,
        public string $institution,
        public string $maskedDestination,
        public string $effectiveFrom,
        public ?string $effectiveTo,
    ) {}
}

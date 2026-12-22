<?php

namespace App\Contracts\Access;

final readonly class LegalEntitySummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $legalForm,
        public string $country,
        public string $currency,
        public string $packCode,
        public int $fiscalYearStartMonth,
        public ?string $taxId,
        public ?string $registrationNumber,
        public bool $isPrimary,
        public string $status,
        public ?string $address = null,
        public ?string $code = null,
    ) {}
}

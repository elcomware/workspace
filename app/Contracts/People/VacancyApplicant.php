<?php

namespace App\Contracts\People;

final readonly class VacancyApplicant
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $phone = null,
        public ?string $experience = null,
        public ?string $portfolio = null,
    ) {}
}

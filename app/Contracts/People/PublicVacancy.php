<?php

namespace App\Contracts\People;

/**
 * A published vacancy, limited to what candidates may see.
 */
final readonly class PublicVacancy
{
    /**
     * @param  list<string>  $stages
     * @param  list<string>  $criteria
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $unit,
        public string $location,
        public ?string $closing,
        public string $description,
        public array $stages,
        public array $criteria,
        public bool $standardStages = false,
    ) {}
}

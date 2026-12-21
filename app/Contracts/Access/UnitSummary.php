<?php

namespace App\Contracts\Access;

final readonly class UnitSummary
{
    /**
     * @param  list<array{id: int, name: string}>  $teams
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?int $parentId = null,
        public ?int $leadMemberId = null,
        public ?string $leadName = null,
        public ?string $officerTitle = null,
        public ?string $charter = null,
        public array $teams = [],
    ) {}
}

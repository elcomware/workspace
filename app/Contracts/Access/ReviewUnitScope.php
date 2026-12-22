<?php

namespace App\Contracts\Access;

final readonly class ReviewUnitScope
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $parentId,
        public ?int $leadMembershipId,
    ) {}
}

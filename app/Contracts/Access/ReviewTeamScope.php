<?php

namespace App\Contracts\Access;

final readonly class ReviewTeamScope
{
    /** @param list<int> $membershipIds Dated, distinct team assignments; not proof of active access. */
    public function __construct(
        public int $id,
        public string $name,
        public int $unitId,
        public ?int $leadMembershipId,
        public array $membershipIds,
    ) {}
}

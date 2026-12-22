<?php

namespace App\Contracts\Access;

final readonly class ReviewScopeSnapshot
{
    /**
     * @param  array<int, ReviewUnitScope>  $units  Keyed by unit ID
     * @param  array<int, ReviewTeamScope>  $teams  Keyed by team ID
     * @param  list<int>  $activeMembershipIds  Current active accounts, not historical status
     */
    public function __construct(
        public array $units,
        public array $teams,
        public array $activeMembershipIds,
    ) {}
}

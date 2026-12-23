<?php

namespace App\Contracts\Strategy;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullPersonalGoalLinks::class)]
interface PersonalGoalLinks
{
    /**
     * Resolve currently owned, approved contribution labels for personal work.
     * An absent key is unavailable; never return private check-in evidence.
     *
     * @param  list<int>  $ids
     * @return array<int,string>
     */
    public function byIds(Organization $org, Membership $actor, array $ids): array;
}

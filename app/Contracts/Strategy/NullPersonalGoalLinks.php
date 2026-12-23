<?php

namespace App\Contracts\Strategy;

use App\Models\Membership;
use App\Models\Organization;

final class NullPersonalGoalLinks implements PersonalGoalLinks
{
    public function byIds(Organization $org, Membership $actor, array $ids): array
    {
        return [];
    }
}

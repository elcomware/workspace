<?php

namespace App\Contracts\Access;

use App\Models\Membership;

final class NullMembershipScopes implements MembershipScopes
{
    public function forMember(Membership $member): array
    {
        return ['roleIds' => [], 'teamIds' => [], 'unitIds' => []];
    }
}

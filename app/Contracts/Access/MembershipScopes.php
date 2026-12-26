<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullMembershipScopes::class)]
interface MembershipScopes
{
    /** @return array{roleIds:list<int>,teamIds:list<int>,unitIds:list<int>} Current global roles and separately scoped memberships. */
    public function forMember(Membership $member): array;
}

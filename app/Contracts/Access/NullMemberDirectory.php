<?php

namespace App\Contracts\Access;

use App\Models\Membership;

/** Falls back to the account name of each active membership. */
final class NullMemberDirectory implements MemberDirectory
{
    public function displayNames(int $organizationId): array
    {
        $names = [];
        foreach (Membership::query()->where('organization_id', $organizationId)->where('status', 'active')->with('user')->orderBy('id')->get() as $member) {
            $names[$member->id] = $member->user->name;
        }

        return $names;
    }
}

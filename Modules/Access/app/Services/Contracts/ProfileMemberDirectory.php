<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\MemberDirectory;
use App\Models\Membership;

final class ProfileMemberDirectory implements MemberDirectory
{
    public function displayNames(int $organizationId): array
    {
        $members = Membership::query()
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->leftJoin('member_profiles', function ($join): void {
                $join->on('member_profiles.organization_id', '=', 'memberships.organization_id')
                    ->on('member_profiles.member_id', '=', 'memberships.id');
            })
            ->where('memberships.organization_id', $organizationId)
            ->where('memberships.status', 'active')
            ->orderBy('memberships.id')
            ->get(['memberships.id', 'users.name', 'member_profiles.display_name']);

        $names = [];
        foreach ($members as $member) {
            $profile = $member->getAttribute('display_name');
            $names[$member->id] = is_string($profile) && $profile !== '' ? $profile : (string) $member->getAttribute('name');
        }

        return $names;
    }
}

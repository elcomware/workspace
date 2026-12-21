<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\MemberDirectory;
use App\Models\Membership;
use Modules\Access\Models\MemberProfile;

final class ProfileMemberDirectory implements MemberDirectory
{
    public function displayNames(int $organizationId): array
    {
        $profiles = MemberProfile::query()
            ->where('organization_id', $organizationId)
            ->pluck('display_name', 'member_id');

        $names = [];
        foreach (Membership::query()->where('organization_id', $organizationId)->where('status', 'active')->with('user')->orderBy('id')->get() as $member) {
            $profile = $profiles->get($member->id);
            $names[$member->id] = is_string($profile) && $profile !== '' ? $profile : $member->user->name;
        }

        return $names;
    }
}

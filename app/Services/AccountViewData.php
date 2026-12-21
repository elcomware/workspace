<?php

namespace App\Services;

use App\Contracts\Access\MembershipRoles;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use Laravel\Fortify\Features;

final class AccountViewData
{
    public function __construct(private readonly MembershipRoles $roles) {}

    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $organization = Organization::query()
            ->whereHas('memberships', static fn ($q) => $q->where('user_id', $user->id)->where('status', 'active'))
            ->orderBy('name')
            ->first(['id', 'name', 'slug']);

        $role = $organization !== null
            ? $this->roles->primaryRoleTitle($user->id, $organization->id)
            : null;

        return [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => $user->avatar_path ? route('avatar.show', ['v' => PeopleDirectory::version($user)]) : null,
            'role' => $role ?? 'Member',
            'organization' => $organization !== null ? $organization->name : 'Workspace',
            'organization_slug' => $organization !== null ? $organization->slug : null,
            'location' => $user->location ?? '',
            'phone' => $user->phone ?? '',
            'bio' => $user->bio ?? '',
            'locale' => $user->locale ?: 'en-GB',
            'timezone' => $user->timezone ?: 'Africa/Lome',
            'time_format' => $user->time_format ?: '24',
            'inbox_badge' => $user->inbox_badge ?: 'on',
            'theme' => $user->theme ?: 'light',
            'two_factor_enabled' => Features::canManageTwoFactorAuthentication() && $user->hasEnabledTwoFactorAuthentication(),
        ];
    }
}

<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Without the Access module nobody holds any permission: memberships still
 * resolve (they are core), but every permission check fails closed.
 */
final class NullAccessControl implements AccessControl
{
    public function activeMembership(User $user, Organization $organization): ?Membership
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }

        return Membership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
    }

    public function effectivePermissionCodes(Membership $membership, ?int $unitId = null, ?int $teamId = null): array
    {
        return [];
    }

    /** @param array<int, string> $codes */
    public function allowsPermissionCodes(array $codes, string $permissionCode): bool
    {
        return false;
    }

    public function resourceCapabilities(array $codes): array
    {
        return [];
    }

    public function lockGlobalPermission(Organization $organization, Membership $actor, string $permissionCode): Membership
    {
        throw new AuthorizationException;
    }

    public function hasPermission(User $user, Organization $organization, string $permissionCode, ?int $unitId = null, ?int $teamId = null): bool
    {
        return false;
    }
}

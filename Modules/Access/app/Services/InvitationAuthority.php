<?php

namespace Modules\Access\Services;

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Models\Role;

final class InvitationAuthority
{
    public function __construct(private readonly AccessContext $access) {}

    /** An org-wide invitation cannot grant permissions the inviter does not hold. */
    public function permits(?Membership $actor, int $organizationId, int $roleId): bool
    {
        if ($actor === null || $actor->status !== 'active' || $actor->organization_id !== $organizationId
            || ! User::query()->whereKey($actor->user_id)->whereNotNull('email_verified_at')->exists()) {
            return false;
        }

        $role = Role::query()->where('organization_id', $organizationId)->find($roleId);
        if ($role === null) {
            return false;
        }

        $codes = $this->access->effectivePermissionCodes($actor);
        if (in_array('access.manage', $codes, true)) {
            return true;
        }

        return in_array('invitations.manage', $codes, true)
            && $role->permissions()->wherePivot('organization_id', $organizationId)
                ->whereNotIn('permissions.code', $codes)->doesntExist();
    }
}

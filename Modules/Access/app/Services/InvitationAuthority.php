<?php

namespace Modules\Access\Services;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Access\Models\Role;

final readonly class InvitationAuthority
{
    public function __construct(private AccessContext $access, private RolePermissionAuthority $roles, private ResourcePermissionCatalog $catalog) {}

    /** An organisation-wide invitation cannot bypass the role assignment authority. */
    public function permits(?Membership $actor, int $organizationId, int $roleId, ?int $teamId = null): bool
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

        return ($teamId === null || $this->access->allowsPermissionCodes($codes, 'teams.manage')) && $this->access->allowsPermissionCodes($codes, 'access.staff_invitations.create') && $this->roles->canAssign($role->code, $this->codes($role), $codes);
    }

    /** Retain the current authority witness until the invitation write or acceptance commits. */
    public function lockPermitted(Organization $organization, Membership $actor, int $roleId): void
    {
        $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.staff_invitations.create');
        $role = Role::query()->where('organization_id', $organization->id)->whereKey($roleId)->lockForUpdate()->first();
        if ($role === null) {
            throw new AuthorizationException;
        }
        $codes = $this->codes($role);
        $actorCodes = $this->access->effectivePermissionCodes($actor);
        if (! $this->roles->canAssign($role->code, $codes, $actorCodes)) {
            throw new AuthorizationException;
        }
        foreach ($codes as $code) {
            if ($this->catalog->registeredGrant($code)) {
                $this->roles->lockDelegation($organization, $actor, $code, $actorCodes);
            } else {
                $this->access->lockGlobalPermission($organization, $actor, $code);
                if ($code === 'roles.manage') {
                    $this->access->lockExactGlobalPermission($organization, $actor, 'access.manage');
                }
            }
        }
    }

    /** @return list<string> */
    private function codes(Role $role): array
    {
        return array_values(DB::table('role_permissions as rp')->where('rp.organization_id', $role->organization_id)->where('rp.role_id', $role->id)
            ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))->orderBy('p.code')->pluck('p.code')->map(fn ($code): string => (string) $code)->all());
    }
}

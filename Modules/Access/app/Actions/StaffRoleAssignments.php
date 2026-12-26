<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\ResourcePermissionCatalog;
use Modules\Access\Services\RolePermissionAuthority;

final readonly class StaffRoleAssignments
{
    public function __construct(private AccessContext $access, private ResourcePermissionCatalog $catalog, private RolePermissionAuthority $authority, private GrantRoleAssignment $grant, private RevokeRoleAssignment $revoke) {}

    /** @param array{member_id:int,role_id:int,unit_id?:int|null,team_id?:int|null,starts?:string|null,ends?:string|null} $data */
    public function create(Organization $organization, Membership $actor, array $data): RoleAssignment
    {
        return DB::transaction(function () use ($organization, $actor, $data): RoleAssignment {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.role_assignments.create');
            $target = Membership::query()->where('organization_id', $organization->id)->whereKey($data['member_id'])->lockForUpdate()->first();
            if ($target === null || $target->id === $actor->id || $target->status !== 'active' || ! User::query()->whereKey($target->user_id)->whereNotNull('email_verified_at')->exists()) {
                throw ValidationException::withMessages(['member_id' => __('Choose another active verified member of this organisation.')]);
            }
            $role = Role::query()->where('organization_id', $organization->id)->whereKey($data['role_id'])->lockForUpdate()->firstOrFail();
            $this->lockRoleAuthority($organization, $actor, $role);
            $unit = $data['unit_id'] ?? null;
            $team = $data['team_id'] ?? null;
            if ($unit !== null && $team !== null) {
                throw ValidationException::withMessages(['scope' => __('Choose one scope within this organisation.')]);
            }
            if ($team !== null && ! DB::table('team_members')->where('organization_id', $organization->id)->where('team_id', $team)->where('member_id', $target->id)->where('starts', '<', now()->addDay()->toDateString())->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', now()->toDateString()))->exists()) {
                throw ValidationException::withMessages(['scope' => __('The member must currently belong to this team.')]);
            }
            $start = isset($data['starts']) && $data['starts'] !== '' ? Carbon::parse($data['starts']) : now();
            $end = isset($data['ends']) && $data['ends'] !== '' ? Carbon::parse($data['ends']) : null;
            if ($end !== null && $end <= $start) {
                throw ValidationException::withMessages(['ends' => __('Access must end after it starts.')]);
            }
            if (RoleAssignment::query()->where('organization_id', $organization->id)->where('member_id', $target->id)->where('role_id', $role->id)->where('unit_id', $unit)->where('team_id', $team)
                ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', $start))
                ->when($end !== null, fn ($q) => $q->where('starts', '<', $end))->exists()) {
                throw ValidationException::withMessages(['role_id' => __('An overlapping role assignment already exists.')]);
            }

            return $this->grant->handle($organization, $actor, $data);
        }, 3);
    }

    public function end(Organization $organization, Membership $actor, RoleAssignment $assignment): RoleAssignment
    {
        return DB::transaction(function () use ($organization, $actor, $assignment): RoleAssignment {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.role_assignments.revoke');
            $assignment = RoleAssignment::query()->where('organization_id', $organization->id)->whereKey($assignment->id)->lockForUpdate()->firstOrFail();
            abort_if($assignment->member_id === $actor->id, 403);
            $role = Role::query()->where('organization_id', $organization->id)->whereKey($assignment->role_id)->lockForUpdate()->firstOrFail();
            $this->lockRoleAuthority($organization, $actor, $role);

            return $this->revoke->handle($organization, $actor, $assignment);
        }, 3);
    }

    private function lockRoleAuthority(Organization $organization, Membership $actor, Role $role): void
    {
        $codes = array_values($role->permissions()->where('permissions.organization_id', $organization->id)->orderBy('code')->pluck('code')->all());
        $actorCodes = $this->access->effectivePermissionCodes($actor);
        abort_unless($this->authority->canAssign($role->code, $codes, $actorCodes), 403);
        foreach ($codes as $code) {
            if ($this->catalog->registeredGrant($code)) {
                $this->authority->lockDelegation($organization, $actor, $code, $actorCodes);
            } else {
                abort_unless($this->authority->canDelegateLegacy($actorCodes, $code), 403);
                $this->access->lockGlobalPermission($organization, $actor, $code);
                if ($code === 'roles.manage') {
                    $this->access->lockExactGlobalPermission($organization, $actor, 'access.manage');
                }
            }
        }
    }
}

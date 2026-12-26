<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\ResourcePermissionCatalog;
use Modules\Access\Services\RolePermissionAuthority;

/** Compatibility editor: exact old grants are never silently discarded. */
final readonly class SyncRolePermissions
{
    public function __construct(private AuditLogger $audit, private AccessContext $access, private ResourcePermissionCatalog $catalog, private RolePermissionAuthority $authority) {}

    /** @param list<int> $permissionIds */
    public function handle(Organization $organization, Membership $actor, Role $role, array $permissionIds, string $expectedRevision): Role
    {
        return DB::transaction(function () use ($organization, $actor, $role, $permissionIds, $expectedRevision): Role {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.roles.update');
            $this->access->lockGlobalPermission($organization, $actor, 'roles.manage');
            $role = Role::query()->where('organization_id', $organization->id)->whereKey($role->id)->lockForUpdate()->firstOrFail();
            $current = array_values($role->permissions()->where('permissions.organization_id', $organization->id)->orderBy('code')->pluck('code')->all());
            abort_unless($this->authority->editable($role, $actor, $current), 403);
            if (! hash_equals($this->authority->revision($current), $expectedRevision)) {
                throw ValidationException::withMessages(['expected_revision' => __('The role changed. Refresh and review the current permissions.')]);
            }
            $desired = Permission::query()->where('organization_id', $organization->id)->whereIn('id', $permissionIds)->orderBy('code')->get(['id', 'code']);
            if ($desired->count() !== count($permissionIds)) {
                throw ValidationException::withMessages(['permission_ids' => __('Choose permissions in this organisation.')]);
            }
            $requested = array_values($desired->pluck('code')->all());
            $added = array_values(array_diff($requested, $current));
            $removed = array_values(array_diff($current, $requested));
            $changes = array_values(array_unique([...$added, ...$removed]));
            $actorCodes = $this->access->effectivePermissionCodes($actor);
            sort($changes, SORT_STRING);
            foreach ($changes as $code) {
                abort_if($code === 'access.manage', 403);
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
            if ($changes !== []) {
                $payload = [];
                foreach ($desired as $permission) {
                    $payload[$permission->id] = ['organization_id' => $organization->id];
                }
                $role->permissions()->sync($payload);
                $this->audit->record($organization, $actor, 'role.permissions_synced', 'role', $role->id, ['permission_ids' => $permissionIds, 'added' => $added, 'removed' => $removed]);
            }

            return $role->load('permissions');
        }, 3);
    }
}

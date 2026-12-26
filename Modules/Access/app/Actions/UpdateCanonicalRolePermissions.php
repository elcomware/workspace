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

final readonly class UpdateCanonicalRolePermissions
{
    public function __construct(private AccessContext $access, private ResourcePermissionCatalog $catalog, private RolePermissionAuthority $authority, private AuditLogger $audit) {}

    /** @param list<string> $codes */
    public function handle(Organization $organization, Membership $actor, int $roleId, array $codes, string $revision, string $reason): Role
    {
        return DB::transaction(function () use ($organization, $actor, $roleId, $codes, $revision, $reason): Role {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'access.roles.update');
            $role = Role::query()->where('organization_id', $organization->id)->whereKey($roleId)->lockForUpdate()->firstOrFail();
            $current = $role->permissions()->where('permissions.organization_id', $organization->id)->orderBy('code')->get(['permissions.id', 'code']);
            $direct = array_values($current->pluck('code')->all());
            abort_unless($this->authority->editable($role, $actor, $direct), 403);
            if (! hash_equals($this->authority->revision($direct), $revision)) {
                throw ValidationException::withMessages(['expected_revision' => __('The role changed. Refresh and review the current permissions.')]);
            }
            if (count($codes) !== count(array_unique($codes)) || array_filter($codes, fn (string $code): bool => ! $this->catalog->registeredGrant($code)) !== []) {
                throw ValidationException::withMessages(['codes' => __('Choose registered resource permissions only.')]);
            }
            $desired = Permission::query()->where('organization_id', $organization->id)->whereIn('code', $codes)->get(['id', 'code']);
            if ($desired->count() !== count($codes)) {
                throw ValidationException::withMessages(['codes' => __('Choose registered resource permissions only.')]);
            }
            $legacy = $current->filter(fn (Permission $permission): bool => ! $this->catalog->registeredGrant($permission->code));
            $before = array_values(array_filter($direct, $this->catalog->registeredGrant(...)));
            $added = array_values(array_diff($codes, $before));
            $removed = array_values(array_diff($before, $codes));
            $actorCodes = $this->access->effectivePermissionCodes($actor);
            $changes = array_values(array_unique([...$added, ...$removed]));
            sort($changes, SORT_STRING);
            foreach ($changes as $code) {
                $this->authority->lockDelegation($organization, $actor, $code, $actorCodes);
            }
            if ($changes === []) {
                return $role;
            }
            $reason = trim($reason);
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw ValidationException::withMessages(['reason' => __('Enter a reason of up to 500 characters.')]);
            }
            $payload = [];
            foreach ($legacy->concat($desired) as $permission) {
                $payload[$permission->id] = ['organization_id' => $organization->id];
            }
            $role->permissions()->sync($payload);
            $this->audit->record($organization, $actor, 'role.canonical_permissions_updated', 'role', $role->id, ['added' => $added, 'removed' => $removed, 'reason' => $reason]);

            return $role;
        }, 3);
    }
}

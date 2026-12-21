<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Services\AuditLogger;

final class SyncRolePermissions
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<int, int> $permissionIds */
    public function handle(Organization $organization, Membership $actor, Role $role, array $permissionIds): Role
    {
        if ($role->organization_id !== $organization->id) {
            abort(404);
        }

        $validIds = Permission::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $permissionIds)
            ->pluck('id')
            ->all();

        $syncPayload = [];
        foreach ($validIds as $id) {
            $syncPayload[$id] = ['organization_id' => $organization->id];
        }

        $role->permissions()->sync($syncPayload);

        $this->audit->record($organization, $actor, 'role.permissions_synced', 'role', $role->id, [
            'permission_ids' => $validIds,
        ]);

        return $role->load('permissions');
    }
}

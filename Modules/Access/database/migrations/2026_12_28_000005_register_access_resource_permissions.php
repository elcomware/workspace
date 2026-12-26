<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Snapshot of the first canonical catalog; later migrations add resources.
    private const array DEFINITIONS = [
        'access.roles.view' => 'View staff role definitions',
        'access.roles.create' => 'Create staff role definitions',
        'access.roles.update' => 'Update staff role permissions',
        'access.roles.manage' => 'View, create and update staff role definitions',
        'access.roles.*' => 'All registered staff role operations',
        'access.role_assignments.view' => 'View staff role assignments',
        'access.role_assignments.create' => 'Assign staff roles within the permitted scope',
        'access.role_assignments.revoke' => 'End staff role assignments',
        'access.role_assignments.manage' => 'View and create staff role assignments',
        'access.role_assignments.*' => 'All registered staff role assignment operations',
    ];

    private const array CONCRETE = [
        'access.roles.view',
        'access.roles.create',
        'access.roles.update',
        'access.role_assignments.view',
        'access.role_assignments.create',
        'access.role_assignments.revoke',
    ];

    public function up(): void
    {
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                $now = now();
                $definitions = [];
                foreach (self::DEFINITIONS as $code => $description) {
                    $definitions[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($definitions);
                $permissionIds = DB::table('permissions')->where('organization_id', $organization->id)
                    ->whereIn('code', self::CONCRETE)->pluck('id')->all();

                // Existing role administrators retain precisely the capabilities
                // their legacy role granted. No wildcard, new membership or scope.
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['access.manage', 'roles.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $permissionIds, $now): void {
                    $rows = [];
                    foreach ($roles as $role) {
                        foreach ($permissionIds as $id) {
                            $rows[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($rows);
                });
            }
        });
    }

    public function down(): void
    {
        // Keep delegated access and immutable audit context on source rollback.
    }
};

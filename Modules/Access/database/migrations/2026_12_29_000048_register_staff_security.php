<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                $now = now();
                DB::table('permissions')->insertOrIgnore([
                    ['organization_id' => $organization->id, 'code' => 'access.staff_security.view', 'description' => 'View staff security controls', 'created_at' => $now, 'updated_at' => $now],
                    ['organization_id' => $organization->id, 'code' => 'access.staff_security.request_reset', 'description' => 'Request password reset instructions for an active staff account', 'created_at' => $now, 'updated_at' => $now],
                ]);
                $permissions = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', ['access.staff_security.view', 'access.staff_security.request_reset'])->pluck('id');
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->where('p.code', 'access.manage');
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $permissions, $now): void {
                    $rows = [];
                    foreach ($roles as $role) {
                        foreach ($permissions as $permission) {
                            $rows[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($rows);
                });
            }
        });
    }

    public function down(): void
    {
        // Preserve explicit grants.
    }
};

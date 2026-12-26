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
                    ['organization_id' => $organization->id, 'code' => 'access.client_security.manage', 'description' => 'Manage client security (view only)', 'created_at' => $now, 'updated_at' => $now],
                    ['organization_id' => $organization->id, 'code' => 'access.client_security.*', 'description' => 'All registered client security operations', 'created_at' => $now, 'updated_at' => $now],
                ]);
                foreach (['view' => 'View client security controls', 'request_reset' => 'Request password reset instructions for a verified client account'] as $operation => $label) {
                    $now = now();
                    $code = 'access.client_security.'.$operation;
                    DB::table('permissions')->insertOrIgnore(['organization_id' => $organization->id, 'code' => $code, 'description' => $label, 'created_at' => $now, 'updated_at' => $now]);
                    $permission = DB::table('permissions')->where('organization_id', $organization->id)->where('code', $code)->value('id');
                    DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                        $query->selectRaw('1')->from('role_permissions as rp')
                            ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                            ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                            ->where('p.code', 'access.manage');
                    })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $permission, $now): void {
                        $rows = [];
                        foreach ($roles as $role) {
                            $rows[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now];
                        }
                        DB::table('role_permissions')->insertOrIgnore($rows);
                    });
                }
            }
        });
    }

    public function down(): void
    {
        // Preserve explicit grants.
    }
};

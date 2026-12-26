<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array DEFINITIONS = [
        'access.staff_accounts.view' => 'View staff accounts',
        'access.staff_accounts.manage' => 'View staff accounts',
        'access.staff_accounts.*' => 'All registered staff account operations',
    ];

    public function up(): void
    {
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach (self::DEFINITIONS as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $permission = DB::table('permissions')->where('organization_id', $organization->id)->where('code', 'access.staff_accounts.view')->value('id');
                // Only prior membership administrators retain this concrete ability; no wildcard or scope expansion.
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['access.manage', 'members.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $permission, $now): void {
                    $rows = [];
                    foreach ($roles as $role) {
                        $rows[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $permission, 'created_at' => $now, 'updated_at' => $now];
                    }
                    DB::table('role_permissions')->insertOrIgnore($rows);
                });
            }
        });
    }

    public function down(): void
    {
        // Preserve existing assignments and audit references on source rollback.
    }
};

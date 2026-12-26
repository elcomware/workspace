<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'access.individual_grants.view' => 'View individual staff permission grants',
            'access.individual_grants.create' => 'Grant a specific staff permission',
            'access.individual_grants.revoke' => 'Revoke an individual staff permission grant',
            'access.individual_grants.manage' => 'View and create individual staff permission grants',
            'access.individual_grants.*' => 'All registered individual grant operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($definitions): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($definitions as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)
                    ->whereIn('code', ['access.individual_grants.view', 'access.individual_grants.create', 'access.individual_grants.revoke'])->pluck('id')->all();
                // Legacy role administrators previously could assign individual
                // rights through a custom role. New direct delegation is bounded
                // by the actual operation and is never a new wildcard.
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['access.manage', 'roles.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $ids, $now): void {
                    $rows = [];
                    foreach ($roles as $role) {
                        foreach ($ids as $id) {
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
        // Preserve recorded permission history.
    }
};

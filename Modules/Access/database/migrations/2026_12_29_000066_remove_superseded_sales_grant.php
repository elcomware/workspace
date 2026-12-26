<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'access.client_purchase_claims.issue' => 'Prepare and replace a verified buyer claim',
            'access.client_purchase_claims.revoke' => 'Revoke a pending buyer claim',
            'access.client_purchase_claims.revoke_binding' => 'Revoke a verified buyer binding',
            'access.client_purchase_claims.*' => 'All registered buyer claim operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($definitions): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($definitions as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', array_filter(array_keys($definitions), fn ($code) => ! str_ends_with($code, '.*')))->pluck('id')->all();
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['sales.manage', 'access.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $ids, $now): void {
                    $grants = [];
                    foreach ($roles as $role) {
                        foreach ($ids as $id) {
                            $grants[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($grants);
                });

                // The previous resource migrations have already mapped every actual Sales operation.
                // Delete the superseded permission and its obsolete references, not users or business records.
                $obsolete = DB::table('permissions')->where('organization_id', $organization->id)->where('code', 'sales.manage')->value('id');
                if ($obsolete !== null) {
                    DB::table('role_permissions')->where('organization_id', $organization->id)->where('permission_id', $obsolete)->delete();
                    DB::table('member_permission_grants')->where('organization_id', $organization->id)->where('permission_id', $obsolete)->delete();
                    DB::table('permissions')->where('organization_id', $organization->id)->where('id', $obsolete)->delete();
                }
            }
        });
    }

    public function down(): void
    {
        // No restoration of superseded broad authority.
    }
};

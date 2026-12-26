<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'documents.brands.create' => 'Create shared brand profiles',
            'documents.brands.update' => 'Revise shared brand profiles and default assignments',
            'documents.brands.manage' => 'View, create and update shared brand profiles',
            'documents.brands.*' => 'All registered brand profile operations',
            'documents.templates.create' => 'Create shared document templates',
            'documents.templates.update' => 'Create revisions of shared document templates',
            'documents.templates.manage' => 'View, create and revise shared document templates',
            'documents.templates.*' => 'All registered document template operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($definitions): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($definitions as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', array_filter(array_keys($definitions), fn (string $code): bool => ! str_ends_with($code, '.manage') && ! str_ends_with($code, '.*')))->pluck('id')->all();
                DB::table('roles')->where('organization_id', $organization->id)->whereExists(function ($query): void {
                    $query->selectRaw('1')->from('role_permissions as rp')
                        ->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->whereColumn('rp.organization_id', 'roles.organization_id')->whereColumn('rp.role_id', 'roles.id')
                        ->whereIn('p.code', ['documents.manage', 'access.manage']);
                })->select('id')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $ids, $now): void {
                    $grants = [];
                    foreach ($roles as $role) {
                        foreach ($ids as $id) {
                            $grants[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($grants);
                });
                $obsolete = DB::table('permissions')->where('organization_id', $organization->id)->where('code', 'documents.manage')->value('id');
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
        // Do not restore superseded broad permission.
    }
};

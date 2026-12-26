<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'documents.entries.view' => 'View own documents',
            'documents.entries.view_all' => 'View all organisation documents',
            'documents.brands.view' => 'View shared brand profiles',
            'documents.templates.view' => 'View shared document templates',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($definitions): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($definitions as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', array_keys($definitions))->pluck('id', 'code');
                DB::table('roles')->where('organization_id', $organization->id)->select('id', 'code')->orderBy('id')->chunkById(100, function ($roles) use ($organization, $ids, $now): void {
                    $grants = [];
                    $oldByRole = DB::table('role_permissions as rp')->join('permissions as p', fn ($join) => $join->on('p.organization_id', 'rp.organization_id')->on('p.id', 'rp.permission_id'))
                        ->where('rp.organization_id', $organization->id)->whereIn('rp.role_id', $roles->pluck('id'))->whereIn('p.code', ['documents.manage', 'access.manage'])
                        ->select('rp.role_id', 'p.code')->get()->groupBy('role_id');
                    foreach ($roles as $role) {
                        $old = $oldByRole->get($role->id, collect())->pluck('code')->all();
                        $baseline = in_array($role->code, ['executive_director', 'operations_officer', 'people_officer', 'finance_officer', 'cms_editor', 'member'], true);
                        if (! $baseline && $old === []) {
                            continue;
                        }
                        foreach ($ids as $code => $id) {
                            if ($code === 'documents.entries.view_all' && ! in_array('access.manage', $old, true)) {
                                continue;
                            }
                            $grants[] = ['organization_id' => $organization->id, 'role_id' => $role->id, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }
                    DB::table('role_permissions')->insertOrIgnore($grants);
                });
            }
        });
    }

    public function down(): void
    {
        // Preserve explicit resource grants.
    }
};

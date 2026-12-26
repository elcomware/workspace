<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $operations = [
            'view' => 'View sales orders',
            'create' => 'Create sales order requests',
            'confirm' => 'Confirm sales order terms',
            'accept' => 'Record buyer order acceptance',
            'cancel' => 'Cancel unaccepted sales orders',
            'export' => 'Export visible sales order rows',
            'manage' => 'View and create sales order requests',
            '*' => 'All registered sales order operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($operations): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($operations as $operation => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => 'sales.orders.'.$operation, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', array_map(fn (string $operation): string => 'sales.orders.'.$operation, ['view', 'create', 'confirm', 'accept', 'cancel', 'export']))->pluck('id')->all();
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
            }
        });
    }

    public function down(): void
    {
        // Preserve explicit resource grants.
    }
};

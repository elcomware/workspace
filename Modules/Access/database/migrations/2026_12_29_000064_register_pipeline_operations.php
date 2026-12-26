<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $operations = [
            'sales.contacts.update' => 'Update sales contact details',
            'sales.pipeline.create' => 'Create sales enquiries',
            'sales.pipeline.update' => 'Update enquiry details and ownership',
            'sales.pipeline.move' => 'Move and reopen sales leads',
            'sales.pipeline.close' => 'Close undecided sales leads',
            'sales.pipeline.import' => 'Import prospect enquiries',
            'sales.pipeline.follow_up' => 'Schedule and complete sales follow-ups',
            'sales.pipeline.log' => 'Record sales activity',
            'sales.pipeline.manage' => 'View, create and update sales enquiries',
            'sales.pipeline.*' => 'All registered pipeline operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($operations): void {
            foreach ($organizations as $organization) {
                $now = now();
                $rows = [];
                foreach ($operations as $operation => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $operation, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
                DB::table('permissions')->where('organization_id', $organization->id)->where('code', 'sales.contacts.manage')->update(['description' => 'View, create and update sales contacts', 'updated_at' => $now]);
                DB::table('permissions')->where('organization_id', $organization->id)->where('code', 'sales.accounts.update')->update(['description' => 'Update client account details and short codes', 'updated_at' => $now]);
                $ids = DB::table('permissions')->where('organization_id', $organization->id)->whereIn('code', ['sales.contacts.update', 'sales.pipeline.create', 'sales.pipeline.update', 'sales.pipeline.move', 'sales.pipeline.close', 'sales.pipeline.import', 'sales.pipeline.follow_up', 'sales.pipeline.log'])->pluck('id')->all();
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

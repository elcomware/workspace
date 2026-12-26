<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $definitions = [
            'documents.entries.create' => 'Create document drafts',
            'documents.entries.update' => 'Revise accessible documents',
            'documents.entries.review' => 'Submit document versions for review',
            'documents.entries.finalize' => 'Mark a document final',
            'documents.entries.archive' => 'Archive or reopen accessible documents',
            'documents.entries.export' => 'Export visible documents',
            'documents.entries.manage' => 'View, create and revise own documents',
            'documents.entries.*' => 'All registered document operations',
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
            }
        });
    }

    public function down(): void
    {
        // Preserve concrete grants.
    }
};

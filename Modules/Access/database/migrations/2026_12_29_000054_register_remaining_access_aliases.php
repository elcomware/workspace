<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $aliases = [
            'access.client_accounts.manage' => 'Manage client accounts (view only)',
            'access.client_accounts.*' => 'All registered client account operations',
            'access.client_projects.manage' => 'Manage client project access (view only)',
            'access.client_projects.*' => 'All registered client project access operations',
            'access.client_learning.manage' => 'Manage client learning access (view only)',
            'access.client_learning.*' => 'All registered client learning access operations',
            'access.staff_security.manage' => 'Manage staff security (view only)',
            'access.staff_security.*' => 'All registered staff security operations',
        ];
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations) use ($aliases): void {
            $now = now();
            foreach ($organizations as $organization) {
                $rows = [];
                foreach ($aliases as $code => $description) {
                    $rows[] = ['organization_id' => $organization->id, 'code' => $code, 'description' => $description, 'created_at' => $now, 'updated_at' => $now];
                }
                DB::table('permissions')->insertOrIgnore($rows);
            }
        });
    }

    public function down(): void
    {
        // Preserve explicit grants.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('organizations')->select('id')->orderBy('id')->chunkById(100, function ($organizations): void {
            $rows = $organizations->map(fn ($org): array => [
                'organization_id' => $org->id,
                'code' => 'learning.manage',
                'description' => 'Manage learning curriculum and its reviewed releases',
                'created_at' => now(),
                'updated_at' => now(),
            ])->all();
            DB::table('permissions')->insertOrIgnore($rows);
        });
    }

    public function down(): void
    {
        // Retain delegated permissions; reverting source must not delete role history.
    }
};

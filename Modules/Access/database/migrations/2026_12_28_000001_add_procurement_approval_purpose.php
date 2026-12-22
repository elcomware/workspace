<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE approval_requests DROP CONSTRAINT approval_requests_protected_context_check');
            DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_protected_context_check CHECK (
                (protected_purpose IS NULL AND protected_binding IS NULL AND protected_author_user_id IS NULL)
                OR (protected_purpose IS NOT NULL AND protected_purpose IN ('financial_configuration', 'procurement_order')
                    AND protected_binding IS NOT NULL AND protected_author_user_id IS NOT NULL)
            )");
        }
    }

    public function down(): void
    {
        if (DB::table('approval_requests')->where('protected_purpose', 'procurement_order')->exists()) {
            throw new RuntimeException('Cannot remove procurement approval protections while review records exist.');
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE approval_requests DROP CONSTRAINT approval_requests_protected_context_check');
            DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_protected_context_check CHECK (
                (protected_purpose IS NULL AND protected_binding IS NULL AND protected_author_user_id IS NULL)
                OR (protected_purpose IS NOT NULL AND protected_purpose = 'financial_configuration'
                    AND protected_binding IS NOT NULL AND protected_author_user_id IS NOT NULL)
            )");
        }
    }
};

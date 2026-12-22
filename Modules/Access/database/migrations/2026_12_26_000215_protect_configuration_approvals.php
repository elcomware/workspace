<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->string('protected_purpose', 40)->nullable();
            $table->char('protected_binding', 64)->nullable();
            $table->foreignId('protected_author_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('protected_author_user_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_protected_context_check CHECK (
                (protected_purpose IS NULL AND protected_binding IS NULL AND protected_author_user_id IS NULL)
                OR (protected_purpose IS NOT NULL AND protected_purpose = 'financial_configuration'
                    AND protected_binding IS NOT NULL AND protected_author_user_id IS NOT NULL)
            )");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE approval_requests DROP CONSTRAINT approval_requests_protected_context_check');
        }
        Schema::table('approval_requests', function (Blueprint $table): void {
            $table->dropIndex(['protected_author_user_id']);
            $table->dropConstrainedForeignId('protected_author_user_id');
            $table->dropColumn(['protected_purpose', 'protected_binding']);
        });
    }
};

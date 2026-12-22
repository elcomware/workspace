<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->uuid('studio_create_attempt')->nullable();
            $table->char('studio_create_fingerprint', 64)->nullable();
            $table->unique(
                ['organization_id', 'owner_id', 'studio_create_attempt'],
                'documents_studio_create_attempt_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropUnique('documents_studio_create_attempt_unique');
            $table->dropColumn(['studio_create_attempt', 'studio_create_fingerprint']);
        });
    }
};

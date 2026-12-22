<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            // Historical printed references belong to their document versions.
            $table->string('internal_reference', 40)->nullable();
            $table->unique(['organization_id', 'internal_reference'], 'documents_internal_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropUnique('documents_internal_reference_unique');
            $table->dropColumn('internal_reference');
        });
    }
};

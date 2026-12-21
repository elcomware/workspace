<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('legal_entities') && ! Schema::hasIndex('legal_entities', 'legal_entities_list_index')) {
            Schema::table('legal_entities', function (Blueprint $table): void {
                $table->index(['organization_id', 'status', 'is_primary', 'name'], 'legal_entities_list_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('legal_entities') && Schema::hasIndex('legal_entities', 'legal_entities_list_index')) {
            Schema::table('legal_entities', function (Blueprint $table): void {
                $table->dropIndex('legal_entities_list_index');
            });
        }
    }
};

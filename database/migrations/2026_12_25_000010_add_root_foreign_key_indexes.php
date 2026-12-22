<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('numbering_schemes', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id'], 'numbering_schemes_org_legal_entity_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('numbering_schemes', function (Blueprint $table): void {
            $table->dropIndex('numbering_schemes_org_legal_entity_fk_idx');
        });
    }
};

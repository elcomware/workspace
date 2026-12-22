<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_reconciliation_records', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'bank_id', 'through', 'id'], 'bank_reconciliation_history_idx');
        });
    }

    public function down(): void
    {
        Schema::table('bank_reconciliation_records', function (Blueprint $table): void {
            $table->dropIndex('bank_reconciliation_history_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'transaction_date', 'id'], 'journal_entries_entity_date_order_idx');
        });
        Schema::table('invoices', function (Blueprint $table): void {
            $table->index(['organization_id', 'legal_entity_id', 'due_on', 'id'], 'invoices_entity_due_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex('invoices_entity_due_order_idx');
        });
        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropIndex('journal_entries_entity_date_order_idx');
        });
    }
};

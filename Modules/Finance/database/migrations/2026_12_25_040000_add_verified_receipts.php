<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Refuse ambiguous historical references; never alter or remove old payments.
        if (DB::table('payments')->selectRaw('1')->whereNotNull('external_reference')
            ->whereRaw("trim(external_reference) <> ''")
            ->groupBy('organization_id')->groupByRaw('lower(trim(external_reference))')->havingRaw('count(*) > 1')->exists()) {
            throw new RuntimeException('Duplicate historical payment references need Finance review before verified receipts can be enabled.');
        }
        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('legal_entity_id')->nullable();
            $table->index(['organization_id', 'legal_entity_id'], 'payment_entity_index');
            $table->foreign(['organization_id', 'legal_entity_id'], 'payment_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX payments_external_reference_unique ON payments (organization_id, lower(trim(external_reference))) WHERE external_reference IS NOT NULL AND trim(external_reference) <> ''");
        Schema::create('verified_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            // This lane implements bank_statement only; provider capture is a separate future source.
            $table->string('source_kind', 32);
            $table->foreignId('bank_transaction_id');
            $table->foreignId('bank_match_id');
            $table->foreignId('journal_line_id');
            $table->foreignId('journal_entry_id');
            $table->foreignId('payment_id');
            $table->foreignId('invoice_id');
            $table->foreignId('verified_by');
            $table->timestampTz('verified_at');
            foreach (['bank_transaction_id' => 'bank_transactions', 'bank_match_id' => 'bank_transaction_matches', 'journal_line_id' => 'journal_lines', 'journal_entry_id' => 'journal_entries', 'payment_id' => 'payments', 'invoice_id' => 'invoices', 'verified_by' => 'memberships'] as $column => $target) {
                $table->foreign(['organization_id', $column], 'verified_receipt_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
            foreach (['bank_transaction_id', 'bank_match_id', 'journal_line_id', 'journal_entry_id', 'payment_id'] as $column) {
                $table->unique(['organization_id', $column], 'verified_receipt_'.$column.'_unique');
            }
            $table->index(['organization_id', 'invoice_id'], 'verified_receipt_invoice_index');
            $table->index(['organization_id', 'verified_by'], 'verified_receipt_actor_index');
        });
    }

    public function down(): void
    {
        if (DB::table('verified_receipts')->exists()) {
            throw new RuntimeException('Verified receipts must be preserved; a downgrade requires Finance review.');
        }
        Schema::dropIfExists('verified_receipts');
        DB::statement('DROP INDEX payments_external_reference_unique');
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign('payment_entity_fk');
            $table->dropIndex('payment_entity_index');
            $table->dropColumn('legal_entity_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliation_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('bank_id');
            $table->foreignId('recorded_by');
            $table->date('from');
            $table->date('through');
            $table->string('currency', 3);
            $table->string('source_reference', 180);
            $table->string('closing', 22);
            $table->string('fingerprint', 64);
            $table->json('evidence');
            $table->timestampTz('evidence_at');
            $table->timestampTz('recorded_at');
            $table->unique(['organization_id', 'bank_id', 'from', 'through'], 'brr_window_unique');
            $table->index(['organization_id', 'legal_entity_id'], 'brr_entity_index');
            $table->index(['organization_id', 'recorded_by'], 'brr_actor_index');
            $table->foreign(['organization_id', 'bank_id'], 'brr_bank_fk')->references(['organization_id', 'id'])->on('bank_accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id'], 'brr_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'brr_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('bank_reconciliation_records')->exists()) {
            throw new RuntimeException('Reconciliation evidence cannot be removed by rollback.');
        }
        Schema::dropIfExists('bank_reconciliation_records');
    }
};

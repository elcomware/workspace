<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receiving_instruction_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('bank_account_id');
            $table->foreignId('ledger_account_id');
            $table->unsignedInteger('version');
            $table->string('method', 24);
            $table->char('region', 2);
            $table->char('currency', 3);
            $table->string('payee', 100);
            $table->string('institution', 100);
            $table->text('destination');
            $table->text('routing')->nullable();
            $table->string('masked_destination', 20);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('author_id');
            $table->foreignId('reviewer_id');
            $table->foreignId('approval_id')->nullable();
            $table->string('binding', 64)->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'legal_entity_id', 'currency', 'region', 'method', 'version'], 'receiving_instruction_version_unique');
            $table->unique(['organization_id', 'approval_id'], 'receiving_instruction_approval_unique');
            $table->index(['organization_id', 'legal_entity_id', 'status', 'currency', 'region', 'method', 'effective_from'], 'receiving_instruction_lookup');
            foreach (['legal_entity_id' => 'legal_entities', 'bank_account_id' => 'bank_accounts', 'ledger_account_id' => 'ledger_accounts', 'author_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests', 'revoked_by' => 'memberships'] as $column => $target) {
                $table->index(['organization_id', $column], 'receiving_instruction_'.$column.'_index');
                $table->foreign(['organization_id', $column], 'receiving_instruction_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE receiving_instruction_versions ADD CONSTRAINT receiving_instruction_method_check CHECK (method IN ('bank', 'mobile_money'))");
            DB::statement("ALTER TABLE receiving_instruction_versions ADD CONSTRAINT receiving_instruction_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'revoked'))");
            DB::statement('ALTER TABLE receiving_instruction_versions ADD CONSTRAINT receiving_instruction_dates_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        }
    }

    public function down(): void
    {
        if (DB::table('receiving_instruction_versions')->exists()) {
            throw new RuntimeException('Receiving instruction history must be preserved; review downgrade first.');
        }
        Schema::dropIfExists('receiving_instruction_versions');
    }
};

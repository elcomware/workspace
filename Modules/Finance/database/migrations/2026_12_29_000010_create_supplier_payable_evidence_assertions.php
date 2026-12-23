<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payable_evidence_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('journal_line_id');
            $table->foreignId('journal_entry_id');
            $table->foreignId('declared_account_id');
            $table->foreignId('submitted_by_member_id');
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->char('currency', 3);
            $table->date('effective_on');
            $table->decimal('original_amount', 20, 4);
            $table->date('fiscal_starts_on');
            $table->date('fiscal_ends_on');
            $table->string('source_document_ref', 100);
            $table->string('source_locator', 100);
            $table->date('source_issued_on');
            $table->date('stated_due_on');
            $table->timestampTz('submitted_at');
            $table->unique(['organization_id', 'id'], 'spep_org_id');
            $table->unique(['organization_id', 'journal_line_id'], 'spep_source_unique');
            $table->index('submitted_by_user_id', 'spep_user');
            foreach ([
                'legal_entity_id' => 'legal_entities',
                'journal_entry_id' => 'journal_entries',
                'declared_account_id' => 'accounts',
                'submitted_by_member_id' => 'memberships',
                'journal_line_id' => 'journal_lines',
            ] as $column => $target) {
                if ($column !== 'journal_line_id') {
                    $table->index(['organization_id', $column], 'spep_'.$column.'_idx');
                }
                $table->foreign(['organization_id', $column], 'spep_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('supplier_payable_evidence_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposal_id');
            $table->foreignId('reviewed_by_member_id');
            $table->foreignId('reviewed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 8);
            $table->timestampTz('reviewed_at');
            $table->unique(['organization_id', 'id'], 'sped_org_id');
            $table->unique(['organization_id', 'proposal_id'], 'sped_once');
            $table->index(['organization_id', 'reviewed_by_member_id'], 'sped_actor');
            $table->index('reviewed_by_user_id', 'sped_user');
            $table->foreign(['organization_id', 'proposal_id'], 'sped_proposal_fk')->references(['organization_id', 'id'])->on('supplier_payable_evidence_proposals')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewed_by_member_id'], 'sped_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE supplier_payable_evidence_decisions ADD CONSTRAINT sped_outcome CHECK (outcome IN ('confirm', 'reject'))");
            DB::statement('ALTER TABLE supplier_payable_evidence_proposals ADD CONSTRAINT spep_bounds CHECK (original_amount > 0 AND fiscal_starts_on <= effective_on AND effective_on <= fiscal_ends_on AND source_issued_on <= stated_due_on)');
        }
    }

    public function down(): void
    {
        if (DB::table('supplier_payable_evidence_proposals')->exists() || DB::table('supplier_payable_evidence_decisions')->exists()) {
            throw new RuntimeException('Recorded supplier evidence cannot be removed by rollback.');
        }
        Schema::dropIfExists('supplier_payable_evidence_decisions');
        Schema::dropIfExists('supplier_payable_evidence_proposals');
    }
};

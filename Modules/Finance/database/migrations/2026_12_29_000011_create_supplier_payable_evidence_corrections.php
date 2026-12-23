<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payable_evidence_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('root_proposal_id');
            $table->unsignedInteger('revision');
            $table->foreignId('previous_correction_id')->nullable();
            $table->string('kind', 8);
            $table->string('reason_code', 24);
            $table->foreignId('declared_account_id')->nullable();
            $table->string('source_document_ref', 100)->nullable();
            $table->string('source_locator', 100)->nullable();
            $table->date('source_issued_on')->nullable();
            $table->date('stated_due_on')->nullable();
            $table->foreignId('submitted_by_member_id');
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_confirmed_author_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->unique(['organization_id', 'id'], 'spec_org_id');
            $table->unique(['organization_id', 'root_proposal_id', 'id'], 'spec_root_id');
            $table->unique(['organization_id', 'root_proposal_id', 'revision'], 'spec_root_rev');
            $table->unique(['organization_id', 'root_proposal_id', 'previous_correction_id'], 'spec_previous_once');
            $table->index(['organization_id', 'declared_account_id'], 'spec_party');
            $table->index(['organization_id', 'submitted_by_member_id'], 'spec_member');
            $table->index('submitted_by_user_id', 'spec_author');
            $table->index('last_confirmed_author_user_id', 'spec_prior_author');
            $table->foreign(['organization_id', 'root_proposal_id'], 'spec_root_fk')->references(['organization_id', 'id'])->on('supplier_payable_evidence_proposals')->restrictOnDelete();
            $table->foreign(['organization_id', 'root_proposal_id', 'previous_correction_id'], 'spec_previous_fk')->references(['organization_id', 'root_proposal_id', 'id'])->on('supplier_payable_evidence_corrections')->restrictOnDelete();
            $table->foreign(['organization_id', 'declared_account_id'], 'spec_party_fk')->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'submitted_by_member_id'], 'spec_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('supplier_payable_evidence_correction_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('root_proposal_id');
            $table->foreignId('correction_id');
            $table->foreignId('reviewed_by_member_id');
            $table->foreignId('reviewed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 8);
            $table->timestampTz('reviewed_at');
            $table->unique(['organization_id', 'id'], 'specd_org_id');
            $table->unique(['organization_id', 'root_proposal_id', 'correction_id'], 'specd_once');
            $table->index(['organization_id', 'reviewed_by_member_id'], 'specd_member');
            $table->index('reviewed_by_user_id', 'specd_user');
            $table->foreign(['organization_id', 'root_proposal_id', 'correction_id'], 'specd_correction_fk')->references(['organization_id', 'root_proposal_id', 'id'])->on('supplier_payable_evidence_corrections')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewed_by_member_id'], 'specd_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE supplier_payable_evidence_corrections ADD CONSTRAINT spec_revision CHECK ((revision = 1 AND previous_correction_id IS NULL) OR (revision > 1 AND previous_correction_id IS NOT NULL))');
            DB::statement("ALTER TABLE supplier_payable_evidence_corrections ADD CONSTRAINT spec_bundle CHECK ((kind = 'replace' AND reason_code IN ('counterparty','source_reference','dates','multiple_fields','reattest') AND declared_account_id IS NOT NULL AND source_document_ref IS NOT NULL AND source_locator IS NOT NULL AND source_issued_on IS NOT NULL AND stated_due_on IS NOT NULL AND source_issued_on <= stated_due_on) OR (kind = 'withdraw' AND reason_code = 'retract_assertion' AND declared_account_id IS NULL AND source_document_ref IS NULL AND source_locator IS NULL AND source_issued_on IS NULL AND stated_due_on IS NULL))");
            DB::statement("ALTER TABLE supplier_payable_evidence_correction_decisions ADD CONSTRAINT specd_outcome CHECK (outcome IN ('confirm','reject'))");
        }
    }

    public function down(): void
    {
        if (DB::table('supplier_payable_evidence_corrections')->exists() || DB::table('supplier_payable_evidence_correction_decisions')->exists()) {
            throw new RuntimeException('Recorded supplier evidence corrections cannot be removed by rollback.');
        }
        Schema::dropIfExists('supplier_payable_evidence_correction_decisions');
        Schema::dropIfExists('supplier_payable_evidence_corrections');
    }
};

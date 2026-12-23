<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_identity_assertions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('account_id');
            $table->unsignedInteger('revision');
            $table->foreignId('previous_assertion_id')->nullable();
            $table->string('kind', 8);
            $table->string('reason_code', 24);
            $table->string('asserted_name', 180)->nullable();
            $table->string('source_issuer_label', 100)->nullable();
            $table->string('asserted_identity_ref', 100)->nullable();
            $table->string('source_record_ref', 100)->nullable();
            $table->string('source_version_ref', 100)->nullable();
            $table->date('observed_on')->nullable();
            $table->foreignId('submitted_by_member_id');
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_confirmed_author_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->unique(['organization_id', 'id'], 'sia_org_id');
            $table->unique(['organization_id', 'legal_entity_id', 'account_id', 'id'], 'sia_scope_id');
            $table->unique(['organization_id', 'legal_entity_id', 'account_id', 'revision'], 'sia_scope_rev');
            $table->unique(['organization_id', 'legal_entity_id', 'account_id', 'previous_assertion_id'], 'sia_previous_once');
            $table->index(['organization_id', 'account_id'], 'sia_account');
            $table->index(['organization_id', 'submitted_by_member_id'], 'sia_member');
            $table->index('submitted_by_user_id', 'sia_author');
            $table->index('last_confirmed_author_user_id', 'sia_prior_author');
            $table->foreign(['organization_id', 'legal_entity_id'], 'sia_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id'], 'sia_account_fk')->references(['organization_id', 'id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'account_id', 'previous_assertion_id'], 'sia_previous_fk')->references(['organization_id', 'legal_entity_id', 'account_id', 'id'])->on('supplier_identity_assertions')->restrictOnDelete();
            $table->foreign(['organization_id', 'submitted_by_member_id'], 'sia_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('supplier_identity_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('account_id');
            $table->foreignId('assertion_id');
            $table->foreignId('reviewed_by_member_id');
            $table->foreignId('reviewed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 8);
            $table->timestampTz('reviewed_at');
            $table->unique(['organization_id', 'id'], 'sid_org_id');
            $table->unique(['organization_id', 'legal_entity_id', 'account_id', 'assertion_id'], 'sid_once');
            $table->index(['organization_id', 'reviewed_by_member_id'], 'sid_member');
            $table->index('reviewed_by_user_id', 'sid_user');
            $table->foreign(['organization_id', 'legal_entity_id', 'account_id', 'assertion_id'], 'sid_assertion_fk')->references(['organization_id', 'legal_entity_id', 'account_id', 'id'])->on('supplier_identity_assertions')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewed_by_member_id'], 'sid_member_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE supplier_identity_assertions ADD CONSTRAINT sia_revision CHECK ((revision = 1 AND previous_assertion_id IS NULL AND kind = 'identify' AND reason_code = 'initial') OR (revision > 1 AND previous_assertion_id IS NOT NULL AND reason_code <> 'initial'))");
            DB::statement("ALTER TABLE supplier_identity_assertions ADD CONSTRAINT sia_bundle CHECK ((kind = 'identify' AND reason_code IN ('initial','identity_correction','source_correction','reattest') AND asserted_name IS NOT NULL AND source_issuer_label IS NOT NULL AND asserted_identity_ref IS NOT NULL AND source_record_ref IS NOT NULL AND source_version_ref IS NOT NULL AND observed_on IS NOT NULL) OR (kind = 'withdraw' AND reason_code = 'withdraw' AND asserted_name IS NULL AND source_issuer_label IS NULL AND asserted_identity_ref IS NULL AND source_record_ref IS NULL AND source_version_ref IS NULL AND observed_on IS NULL))");
            DB::statement("ALTER TABLE supplier_identity_decisions ADD CONSTRAINT sid_outcome CHECK (outcome IN ('confirm','reject'))");
        }
    }

    public function down(): void
    {
        if (DB::table('supplier_identity_assertions')->exists() || DB::table('supplier_identity_decisions')->exists()) {
            throw new RuntimeException('Recorded supplier identity assertions cannot be removed by rollback.');
        }
        Schema::dropIfExists('supplier_identity_decisions');
        Schema::dropIfExists('supplier_identity_assertions');
    }
};

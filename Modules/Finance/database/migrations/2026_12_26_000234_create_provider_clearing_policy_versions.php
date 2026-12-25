<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_clearing_policy_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->string('provider', 40);
            // Merchant identity, never a token or secret.
            $table->string('merchant', 128);
            $table->string('mode', 10);
            $table->char('currency', 3);
            $table->unsignedInteger('version');
            $table->foreignId('clearing_account_id');
            $table->foreignId('receivable_account_id');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('author_id');
            $table->foreignId('reviewer_id');
            $table->foreignId('approval_id')->nullable();
            $table->char('binding', 64)->nullable();
            $table->string('status', 16);
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'legal_entity_id', 'provider', 'merchant', 'mode', 'currency', 'version'], 'pcp_version_unique');
            $table->unique(['organization_id', 'approval_id'], 'pcp_approval_unique');
            $table->index(['organization_id', 'legal_entity_id', 'provider', 'merchant', 'mode', 'currency', 'status', 'effective_from'], 'pcp_context_idx');
            foreach (['legal_entity_id' => 'legal_entities', 'clearing_account_id' => 'ledger_accounts', 'receivable_account_id' => 'ledger_accounts', 'author_id' => 'memberships', 'reviewer_id' => 'memberships', 'approval_id' => 'approval_requests', 'revoked_by' => 'memberships'] as $column => $target) {
                $table->index(['organization_id', $column], 'pcp_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'pcp_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE provider_clearing_policy_versions ADD CONSTRAINT pcp_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'revoked'))");
            DB::statement("ALTER TABLE provider_clearing_policy_versions ADD CONSTRAINT pcp_mode_check CHECK (mode IN ('sandbox', 'live'))");
            DB::statement('ALTER TABLE provider_clearing_policy_versions ADD CONSTRAINT pcp_distinct_check CHECK (clearing_account_id <> receivable_account_id AND author_id <> reviewer_id)');
            DB::statement('ALTER TABLE provider_clearing_policy_versions ADD CONSTRAINT pcp_dates_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        }
    }

    public function down(): void
    {
        if (DB::table('provider_clearing_policy_versions')->exists()) {
            throw new RuntimeException('Provider clearing policy and classification history must be retained.');
        }
        Schema::dropIfExists('provider_clearing_policy_versions');
    }
};

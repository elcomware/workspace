<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->activations('payroll_parameter_activations', 'payroll_parameter_revocations', 'payroll_estimate_parameter_versions', 'ppa');
        $this->activations('payroll_employer_activations', 'payroll_employer_revocations', 'payroll_estimate_employers', 'pea');

        Schema::create('reviewed_payroll_estimates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('employment_contract_id');
            $table->foreignId('parameter_activation_id');
            $table->foreignId('employer_activation_id');
            $table->foreignId('recorded_by');
            $table->date('assessment_date');
            $table->date('fiscal_year_starts_on');
            $table->date('fiscal_year_ends_on');
            $table->char('currency', 3);
            $table->string('frequency', 16);
            $table->string('code', 40);
            $table->decimal('base', 20, 4);
            $table->decimal('value', 20, 4);
            $table->decimal('amount', 20, 4);
            $table->char('contract_fingerprint', 64);
            $table->jsonb('calculation_basis');
            $table->timestampTz('recorded_at');

            $table->index(['organization_id', 'employment_contract_id', 'legal_entity_id', 'id'], 'rpe_history_idx');
            $table->index(['organization_id', 'employment_contract_id', 'legal_entity_id', 'fiscal_year_starts_on', 'id'], 'rpe_fiscal_history_idx');
            $table->index(['organization_id', 'legal_entity_id', 'parameter_activation_id'], 'rpe_parameter_idx');
            $table->index(['organization_id', 'legal_entity_id', 'employer_activation_id'], 'rpe_employer_idx');
            $table->index(['organization_id', 'recorded_by'], 'rpe_actor_idx');
            $table->foreign(['organization_id', 'employment_contract_id'], 'rpe_contract_fk')
                ->references(['organization_id', 'id'])->on('employment_contracts')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'parameter_activation_id'], 'rpe_parameter_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('payroll_parameter_activations')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'employer_activation_id'], 'rpe_employer_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('payroll_employer_activations')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'rpe_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reviewed_payroll_estimates ADD CONSTRAINT rpe_values_check CHECK (base >= 0 AND value >= 0 AND amount >= 0 AND fiscal_year_starts_on <= assessment_date AND assessment_date <= fiscal_year_ends_on)');
        }
    }

    private function activations(string $tableName, string $revocations, string $versions, string $prefix): void
    {
        Schema::create($tableName, function (Blueprint $table) use ($versions, $prefix): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('version_id');
            $table->foreignId('approval_id');
            $table->foreignId('activated_by');
            $table->char('fingerprint', 64);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('fiscal_year_starts_on');
            $table->date('fiscal_year_ends_on');
            $table->timestampTz('activated_at');

            $table->unique(['organization_id', 'legal_entity_id', 'version_id'], $prefix.'_version_key');
            $table->unique(['organization_id', 'legal_entity_id', 'id'], $prefix.'_entity_key');
            $table->index(['organization_id', 'approval_id'], $prefix.'_approval_idx');
            $table->index(['organization_id', 'activated_by'], $prefix.'_actor_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'version_id'], $prefix.'_version_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on($versions)->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'], $prefix.'_approval_fk')
                ->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'activated_by'], $prefix.'_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create($revocations, function (Blueprint $table) use ($tableName, $prefix): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('activation_id');
            $table->foreignId('revoked_by');
            $table->timestampTz('revoked_at');

            $table->unique(['organization_id', 'legal_entity_id', 'activation_id'], $prefix.'_revoke_key');
            $table->index(['organization_id', 'revoked_by'], $prefix.'_revoke_actor_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], $prefix.'_revoke_activation_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on($tableName)->restrictOnDelete();
            $table->foreign(['organization_id', 'revoked_by'], $prefix.'_revoke_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE {$tableName} ADD CONSTRAINT {$prefix}_window_check CHECK (fiscal_year_starts_on <= starts_on AND starts_on <= ends_on AND ends_on <= fiscal_year_ends_on)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviewed_payroll_estimates');
        Schema::dropIfExists('payroll_parameter_revocations');
        Schema::dropIfExists('payroll_employer_revocations');
        Schema::dropIfExists('payroll_parameter_activations');
        Schema::dropIfExists('payroll_employer_activations');
    }
};

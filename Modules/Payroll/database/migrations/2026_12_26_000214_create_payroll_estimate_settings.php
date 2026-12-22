<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_estimate_employers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employment_contract_id');
            $table->foreignId('legal_entity_id');
            $table->foreignId('recorded_by');
            $table->string('provenance', 16);
            $table->string('source_reference', 320);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampTz('recorded_at');
            $table->index(['organization_id', 'employment_contract_id', 'effective_from', 'id'], 'payroll_estimate_employers_contract_latest');
            $table->index(['organization_id', 'legal_entity_id']);
            $table->index(['organization_id', 'recorded_by']);
            $table->foreign(['organization_id', 'employment_contract_id'], 'payroll_estimate_employers_contract_fk')
                ->references(['organization_id', 'id'])->on('employment_contracts')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id'], 'payroll_estimate_employers_entity_fk')
                ->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'payroll_estimate_employers_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('payroll_estimate_parameter_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('recorded_by');
            $table->string('code', 40);
            $table->string('label', 120);
            $table->string('method', 24);
            $table->decimal('value', 20, 4);
            $table->char('currency', 3);
            $table->string('provenance', 16);
            $table->string('source_reference', 320);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampTz('recorded_at');
            $table->index(['organization_id', 'legal_entity_id', 'code', 'effective_from', 'id'], 'payroll_estimate_params_entity_latest');
            $table->index(['organization_id', 'recorded_by'], 'payroll_estimate_params_actor_idx');
            $table->foreign(['organization_id', 'legal_entity_id'], 'payroll_estimate_params_entity_fk')
                ->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'payroll_estimate_params_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payroll_estimate_employers ADD CONSTRAINT payroll_estimate_employers_values_check CHECK (
                provenance IN ('synthetic', 'unverified') AND (effective_to IS NULL OR effective_to >= effective_from)
            )");
            DB::statement("ALTER TABLE payroll_estimate_parameter_versions ADD CONSTRAINT payroll_estimate_params_values_check CHECK (
                provenance IN ('synthetic', 'unverified') AND (effective_to IS NULL OR effective_to >= effective_from)
                AND value >= 0 AND (method = 'fixed' OR (method = 'percent_of_base' AND value <= 100))
            )");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_estimate_parameter_versions');
        Schema::dropIfExists('payroll_estimate_employers');
    }
};

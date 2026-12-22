<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_tax_policy_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('recorded_by');
            $table->string('treatment', 16);
            $table->decimal('rate', 7, 4);
            $table->string('provenance', 16);
            $table->string('source_reference', 320);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampTz('recorded_at');
            $table->unique(['organization_id', 'legal_entity_id', 'id'], 'invoice_tax_policy_versions_entity_id_unique');
            $table->index(['organization_id', 'legal_entity_id', 'treatment', 'effective_from', 'id'], 'invoice_tax_policy_versions_effective_idx');
            $table->index(['organization_id', 'recorded_by']);
            $table->foreign(['organization_id', 'legal_entity_id'], 'invoice_tax_policy_versions_entity_fk')
                ->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'invoice_tax_policy_versions_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('invoice_tax_estimates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('invoice_id');
            $table->foreignId('policy_version_id');
            $table->foreignId('recorded_by');
            $table->date('assessment_date');
            $table->char('currency', 3);
            $table->string('treatment', 16);
            $table->decimal('rate', 7, 4);
            $table->string('provenance', 16);
            $table->decimal('net', 20, 4);
            $table->decimal('estimated_tax', 20, 4);
            $table->decimal('gross', 20, 4);
            $table->char('line_fingerprint', 64);
            $table->timestampTz('recorded_at');
            $table->index(['organization_id', 'invoice_id', 'id'], 'invoice_tax_estimates_invoice_recent');
            $table->index(['organization_id', 'legal_entity_id', 'policy_version_id'], 'invoice_tax_estimates_policy_version');
            $table->index(['organization_id', 'recorded_by']);
            $table->foreign(['organization_id', 'legal_entity_id'], 'invoice_tax_estimates_entity_fk')
                ->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'invoice_id'], 'invoice_tax_estimates_invoice_fk')
                ->references(['organization_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'policy_version_id'], 'invoice_tax_estimates_policy_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('invoice_tax_policy_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'invoice_tax_estimates_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE invoice_tax_policy_versions ADD CONSTRAINT invoice_tax_policy_versions_values_check CHECK (
                provenance IN ('synthetic', 'unverified') AND (effective_to IS NULL OR effective_to >= effective_from)
                AND ((treatment = 'taxable' AND rate > 0 AND rate <= 100) OR (treatment IN ('zero_rated', 'exempt', 'out_of_scope') AND rate = 0))
            )");
            DB::statement('ALTER TABLE invoice_tax_estimates ADD CONSTRAINT invoice_tax_estimates_amounts_check CHECK (
                net >= 0 AND estimated_tax >= 0 AND gross = net + estimated_tax
            )');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_tax_estimates');
        Schema::dropIfExists('invoice_tax_policy_versions');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviewed_invoice_tax_activations', function (Blueprint $table): void {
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

            $table->unique(['organization_id', 'legal_entity_id', 'version_id'], 'rita_version_key');
            $table->unique(['organization_id', 'legal_entity_id', 'id'], 'rita_entity_key');
            $table->index(['organization_id', 'approval_id'], 'rita_approval_idx');
            $table->index(['organization_id', 'activated_by'], 'rita_actor_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'version_id'], 'rita_version_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('invoice_tax_policy_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'], 'rita_approval_fk')
                ->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'activated_by'], 'rita_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('reviewed_invoice_tax_revocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('activation_id');
            $table->foreignId('revoked_by');
            $table->timestampTz('revoked_at');

            $table->unique(['organization_id', 'legal_entity_id', 'activation_id'], 'ritr_activation_key');
            $table->index(['organization_id', 'revoked_by'], 'ritr_actor_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], 'ritr_activation_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('reviewed_invoice_tax_activations')->restrictOnDelete();
            $table->foreign(['organization_id', 'revoked_by'], 'ritr_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('reviewed_invoice_tax_estimates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('invoice_id');
            $table->foreignId('activation_id');
            $table->foreignId('recorded_by');
            $table->date('assessment_date');
            $table->date('fiscal_year_starts_on');
            $table->date('fiscal_year_ends_on');
            $table->char('currency', 3);
            $table->string('treatment', 16);
            $table->decimal('rate', 7, 4);
            $table->decimal('net', 20, 4);
            $table->decimal('estimated_tax', 20, 4);
            $table->decimal('gross', 20, 4);
            $table->char('line_fingerprint', 64);
            $table->jsonb('calculation_basis');
            $table->timestampTz('recorded_at');

            $table->index(['organization_id', 'invoice_id', 'legal_entity_id', 'id'], 'rite_invoice_idx');
            $table->index(['organization_id', 'invoice_id', 'legal_entity_id', 'fiscal_year_starts_on', 'id'], 'rite_fiscal_history_idx');
            $table->index(['organization_id', 'legal_entity_id', 'activation_id'], 'rite_activation_idx');
            $table->index(['organization_id', 'recorded_by'], 'rite_actor_idx');
            $table->foreign(['organization_id', 'invoice_id'], 'rite_invoice_fk')
                ->references(['organization_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], 'rite_activation_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('reviewed_invoice_tax_activations')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'rite_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE reviewed_invoice_tax_activations ADD CONSTRAINT rita_window_check CHECK (fiscal_year_starts_on <= starts_on AND starts_on <= ends_on AND ends_on <= fiscal_year_ends_on)');
            DB::statement('ALTER TABLE reviewed_invoice_tax_estimates ADD CONSTRAINT rite_amount_check CHECK (net >= 0 AND estimated_tax >= 0 AND gross = net + estimated_tax AND fiscal_year_starts_on <= assessment_date AND assessment_date <= fiscal_year_ends_on)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviewed_invoice_tax_estimates');
        Schema::dropIfExists('reviewed_invoice_tax_revocations');
        Schema::dropIfExists('reviewed_invoice_tax_activations');
    }
};

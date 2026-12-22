<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draft_invoice_tax_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('invoice_id');
            // A draft edit can replace the line; its historic evidence must remain.
            $table->unsignedBigInteger('line_id');
            $table->foreignId('activation_id');
            $table->foreignId('applied_by');
            $table->char('draft_fingerprint', 64);
            $table->char('currency', 3);
            $table->date('issue_date');
            $table->date('fiscal_year_starts_on');
            $table->date('fiscal_year_ends_on');
            $table->string('treatment', 16);
            $table->decimal('rate', 7, 4);
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('net', 20, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('gross', 20, 4);
            $table->jsonb('policy_evidence');
            $table->timestampTz('applied_at');

            $table->index(['organization_id', 'invoice_id', 'id'], 'dita_invoice_idx');
            $table->index(['organization_id', 'legal_entity_id', 'activation_id'], 'dita_activation_idx');
            $table->index(['organization_id', 'applied_by'], 'dita_actor_idx');
            $table->foreign(['organization_id', 'invoice_id'], 'dita_invoice_fk')
                ->references(['organization_id', 'id'])->on('invoices')->restrictOnDelete();
            $table->foreign(['organization_id', 'legal_entity_id', 'activation_id'], 'dita_activation_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('reviewed_invoice_tax_activations')->restrictOnDelete();
            $table->foreign(['organization_id', 'applied_by'], 'dita_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE draft_invoice_tax_applications ADD CONSTRAINT dita_totals_check CHECK (
                quantity > 0 AND unit_price > 0 AND net > 0 AND tax >= 0 AND gross = net + tax
                AND fiscal_year_starts_on <= issue_date AND issue_date <= fiscal_year_ends_on
            )');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('draft_invoice_tax_applications');
    }
};

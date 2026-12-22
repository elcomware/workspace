<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('draft_invoice_tax_applications', function (Blueprint $table): void {
            $table->unique(['organization_id', 'legal_entity_id', 'invoice_id', 'id'], 'dita_exact_application_key');
        });

        Schema::create('issued_invoice_tax_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('invoice_id');
            $table->foreignId('application_id');
            $table->string('issued_reference', 60);
            $table->date('issue_date');
            $table->char('currency', 3);
            $table->decimal('net', 20, 4);
            $table->decimal('tax', 20, 4);
            $table->decimal('gross', 20, 4);
            $table->timestampTz('frozen_at');

            $table->unique(['organization_id', 'invoice_id'], 'iits_invoice_key');
            $table->index(['organization_id', 'legal_entity_id', 'invoice_id', 'application_id'], 'iits_application_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'invoice_id', 'application_id'], 'iits_application_fk')
                ->references(['organization_id', 'legal_entity_id', 'invoice_id', 'id'])->on('draft_invoice_tax_applications')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE issued_invoice_tax_snapshots ADD CONSTRAINT iits_amounts_check CHECK (net > 0 AND tax >= 0 AND gross = net + tax)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_invoice_tax_snapshots');
        Schema::table('draft_invoice_tax_applications', function (Blueprint $table): void {
            $table->dropUnique('dita_exact_application_key');
        });
    }
};

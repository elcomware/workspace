<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entity_accounting_year_windows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('start_month');
            $table->foreignId('confirmed_by');
            $table->timestampTz('confirmed_at');
            $table->unique(['organization_id', 'id'], 'eay_org_id');
            $table->unique(['organization_id', 'legal_entity_id', 'starts_on'], 'eay_entity_start');
            $table->index(['organization_id', 'confirmed_by'], 'eay_actor');
            $table->foreign(['organization_id', 'legal_entity_id'], 'eay_entity_fk')
                ->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'confirmed_by'], 'eay_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE entity_accounting_year_windows ADD CONSTRAINT eay_bounds CHECK (starts_on <= ends_on AND start_month BETWEEN 1 AND 12)');
            // Built-in range operators avoid requiring a database extension.
            DB::statement("ALTER TABLE entity_accounting_year_windows ADD CONSTRAINT eay_no_overlap EXCLUDE USING gist (
                int8range(organization_id, organization_id, '[]') WITH &&,
                int8range(legal_entity_id, legal_entity_id, '[]') WITH &&,
                daterange(starts_on, ends_on, '[]') WITH &&
            )");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('entity_accounting_year_windows');
    }
};

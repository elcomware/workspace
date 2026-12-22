<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting_rate_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->string('purpose', 24);
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->date('rate_on');
            $table->unique(['organization_id', 'legal_entity_id', 'id'], 'rre_scoped_id');
            $table->unique(['organization_id', 'legal_entity_id', 'purpose', 'base_currency', 'quote_currency', 'rate_on'], 'rre_direction_date');
            $table->index(['organization_id', 'legal_entity_id', 'rate_on', 'id'], 'rre_register_page');
            $table->foreign(['organization_id', 'legal_entity_id'], 'rre_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
        });
        Schema::create('reporting_rate_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('entry_id');
            $table->unsignedInteger('version');
            // An exact canonical decimal string is never rounded by database drivers.
            $table->string('rate', 25);
            $table->string('source_reference', 320);
            $table->foreignId('recorded_by');
            $table->timestampTz('recorded_at');
            $table->unique(['organization_id', 'legal_entity_id', 'entry_id', 'version'], 'rrv_version');
            $table->index(['organization_id', 'recorded_by'], 'rrv_actor_index');
            $table->foreign(['organization_id', 'legal_entity_id', 'entry_id'], 'rrv_entry_fk')->references(['organization_id', 'legal_entity_id', 'id'])->on('reporting_rate_entries')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'rrv_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE reporting_rate_entries ADD CONSTRAINT rre_record_only CHECK (purpose = 'reporting_close' AND base_currency <> quote_currency)");
            DB::statement("ALTER TABLE reporting_rate_versions ADD CONSTRAINT rrv_exact_rate CHECK (version > 0 AND rate <> '0' AND rate ~ '^(0|[1-9][0-9]{0,11})([.][0-9]{0,11}[1-9])?$' AND length(btrim(source_reference)) > 0)");
        }
    }

    public function down(): void
    {
        if (DB::table('reporting_rate_entries')->exists()) {
            throw new RuntimeException('Cannot roll back a reporting rate register with recorded history.');
        }
        Schema::dropIfExists('reporting_rate_versions');
        Schema::dropIfExists('reporting_rate_entries');
    }
};

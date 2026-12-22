<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jurisdiction_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('recorded_by');
            $table->string('pack_code', 32);
            $table->string('reference_version', 71);
            $table->text('reference_source')->nullable();
            $table->string('source_reference', 320);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampTz('recorded_at');
            $table->index(['organization_id', 'legal_entity_id', 'pack_code', 'recorded_at', 'id'], 'jurisdiction_reviews_entity_recent');
            $table->index(['organization_id', 'recorded_by'], 'jurisdiction_reviews_actor');
            $table->index('pack_code');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('pack_code')->references('code')->on('jurisdiction_packs')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE jurisdiction_reviews ADD CONSTRAINT jurisdiction_reviews_interval CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jurisdiction_reviews');
    }
};

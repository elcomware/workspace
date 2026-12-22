<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('governance_review_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->string('title', 120);
            $table->foreignId('created_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['organization_id', 'legal_entity_id', 'id'], 'gri_org_entity_id');
            $table->index(['organization_id', 'created_by'], 'gri_actor_index');
            $table->foreign(['organization_id', 'legal_entity_id'], 'gri_entity_fk')->references(['organization_id', 'id'])->on('legal_entities')->restrictOnDelete();
            $table->foreign(['organization_id', 'created_by'], 'gri_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('governance_review_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('item_id');
            $table->integer('version');
            $table->date('effective_on');
            $table->date('due_on');
            $table->string('source_reference', 320)->nullable();
            $table->foreignId('recorded_by');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->unique(['organization_id', 'legal_entity_id', 'item_id', 'id'], 'grr_scoped_id');
            $table->unique(['organization_id', 'legal_entity_id', 'item_id', 'version'], 'grr_scoped_version');
            $table->unique(['organization_id', 'legal_entity_id', 'item_id', 'effective_on'], 'grr_scoped_effective');
            $table->index(['organization_id', 'recorded_by'], 'grr_actor_index');
            $table->foreign(['organization_id', 'legal_entity_id', 'item_id'], 'grr_item_fk')->references(['organization_id', 'legal_entity_id', 'id'])->on('governance_review_items')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'grr_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('governance_review_completions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('item_id');
            $table->foreignId('revision_id');
            $table->foreignId('completed_by');
            $table->timestampTz('completed_at')->useCurrent();
            $table->unique(['organization_id', 'legal_entity_id', 'item_id'], 'grc_scoped_item');
            $table->index(['organization_id', 'legal_entity_id', 'item_id', 'revision_id'], 'grc_revision_index');
            $table->index(['organization_id', 'completed_by'], 'grc_actor_index');
            $table->foreign(['organization_id', 'legal_entity_id', 'item_id', 'revision_id'], 'grc_revision_fk')->references(['organization_id', 'legal_entity_id', 'item_id', 'id'])->on('governance_review_revisions')->restrictOnDelete();
            $table->foreign(['organization_id', 'completed_by'], 'grc_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE governance_review_revisions ADD CONSTRAINT grr_dates_check CHECK (due_on >= effective_on AND version > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('governance_review_completions');
        Schema::dropIfExists('governance_review_revisions');
        Schema::dropIfExists('governance_review_items');
    }
};

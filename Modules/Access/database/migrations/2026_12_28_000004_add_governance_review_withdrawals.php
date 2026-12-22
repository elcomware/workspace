<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('governance_review_revisions', function (Blueprint $table): void {
            $table->dropUnique('grr_scoped_effective');
            $table->index(['organization_id', 'legal_entity_id', 'item_id', 'effective_on'], 'grr_effective_index');
        });
        Schema::create('governance_review_withdrawals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('item_id');
            $table->foreignId('revision_id');
            $table->foreignId('withdrawn_by');
            $table->timestampTz('withdrawn_at')->useCurrent();
            $table->unique(['organization_id', 'legal_entity_id', 'item_id', 'revision_id'], 'grw_scoped_revision');
            $table->index(['organization_id', 'withdrawn_by'], 'grw_actor_index');
            $table->foreign(['organization_id', 'legal_entity_id', 'item_id', 'revision_id'], 'grw_revision_fk')->references(['organization_id', 'legal_entity_id', 'item_id', 'id'])->on('governance_review_revisions')->restrictOnDelete();
            $table->foreign(['organization_id', 'withdrawn_by'], 'grw_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('governance_review_withdrawals')->exists()) {
            throw new RuntimeException('Cannot roll back governance review withdrawals after history has been recorded.');
        }

        // Reinstating the old constraint must succeed before discarding the empty table.
        Schema::table('governance_review_revisions', function (Blueprint $table): void {
            $table->unique(['organization_id', 'legal_entity_id', 'item_id', 'effective_on'], 'grr_scoped_effective');
            $table->dropIndex('grr_effective_index');
        });
        Schema::dropIfExists('governance_review_withdrawals');
    }
};

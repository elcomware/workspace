<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_tax_estimate_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('legal_entity_id');
            $table->foreignId('version_id');
            $table->foreignId('approval_id');
            $table->foreignId('reviewer_id');
            $table->char('fingerprint', 64);
            $table->jsonb('snapshot');
            $table->timestampTz('requested_at');
            $table->unique(['organization_id', 'legal_entity_id', 'version_id'], $table->getTable().'_version_unique');
            $table->unique(['organization_id', 'approval_id'], $table->getTable().'_approval_unique');
            $table->index(['organization_id', 'reviewer_id'], $table->getTable().'_reviewer_idx');
            $table->foreign(['organization_id', 'legal_entity_id', 'version_id'], $table->getTable().'_version_fk')
                ->references(['organization_id', 'legal_entity_id', 'id'])->on('invoice_tax_policy_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'], $table->getTable().'_approval_fk')
                ->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'], $table->getTable().'_reviewer_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_tax_estimate_reviews');
    }
};

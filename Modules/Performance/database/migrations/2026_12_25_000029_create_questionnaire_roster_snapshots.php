<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_questionnaire_roster_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('proposal_id');
            $table->foreignId('template_version_id');
            $table->string('mode', 16);
            $table->jsonb('snapshot');
            $table->unique(['organization_id', 'proposal_id'], 'rq_roster_proposal_unique');
            $table->index(['organization_id', 'template_version_id'], 'rq_roster_template_idx');
            $table->foreign(['organization_id', 'proposal_id'], 'rq_roster_proposal_fk')->references(['organization_id', 'id'])->on('review_roster_proposals')->restrictOnDelete();
            $table->foreign(['organization_id', 'template_version_id'], 'rq_roster_template_fk')->references(['organization_id', 'id'])->on('review_template_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_questionnaire_roster_snapshots');
    }
};

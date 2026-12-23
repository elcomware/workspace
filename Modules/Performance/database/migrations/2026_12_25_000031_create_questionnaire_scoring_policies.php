<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_scoring_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id');
            $table->foreignId('template_version_id');
            $table->foreignId('predecessor_id')->nullable();
            $table->foreignId('published_by');
            $table->unsignedInteger('version');
            $table->jsonb('definition');
            $table->string('reason', 500);
            $table->timestampTz('published_at');
            $scope = ['organization_id', 'cycle_id', 'template_version_id'];
            $table->unique([...$scope, 'version'], 'qsp_version_unique');
            $table->unique([...$scope, 'id'], 'qsp_identity_unique');
            $table->index([...$scope, 'predecessor_id'], 'qsp_predecessor_idx');
            $table->index(['organization_id', 'template_version_id'], 'qsp_template_idx');
            $table->index(['organization_id', 'published_by'], 'qsp_publisher_idx');
            $table->foreign(['organization_id', 'cycle_id'], 'qsp_cycle_fk')->references(['organization_id', 'id'])->on('review_cycles')->restrictOnDelete();
            $table->foreign(['organization_id', 'template_version_id'], 'qsp_template_fk')->references(['organization_id', 'id'])->on('review_template_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'published_by'], 'qsp_publisher_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign([...$scope, 'predecessor_id'], 'qsp_predecessor_fk')->references([...$scope, 'id'])->on('questionnaire_scoring_policies')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_scoring_policies');
    }
};

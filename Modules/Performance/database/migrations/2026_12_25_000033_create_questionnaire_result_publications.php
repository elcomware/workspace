<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_result_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_id');
            $table->foreignId('moderation_snapshot_id');
            $table->foreignId('predecessor_id')->nullable();
            $table->foreignId('published_by');
            $table->foreignId('audience_membership_id')->nullable();
            $table->foreignId('subject_membership_id')->nullable();
            $table->unsignedInteger('version');
            $table->jsonb('result');
            $table->string('reason', 500);
            $table->timestampTz('published_at');
            $scope = ['organization_id', 'target_id'];
            $table->unique([...$scope, 'id'], 'qrp_identity_unique');
            $table->unique([...$scope, 'version'], 'qrp_version_unique');
            $table->unique([...$scope, 'moderation_snapshot_id'], 'qrp_moderation_unique');
            $table->index([...$scope, 'predecessor_id'], 'qrp_prior_idx');
            $table->index(['organization_id', 'published_by'], 'qrp_publisher_idx');
            $table->index(['organization_id', 'audience_membership_id'], 'qrp_audience_idx');
            $table->index(['organization_id', 'subject_membership_id'], 'qrp_subject_idx');
            $table->foreign([...$scope, 'moderation_snapshot_id'], 'qrp_moderation_fk')->references([...$scope, 'id'])->on('questionnaire_moderation_snapshots')->restrictOnDelete();
            $table->foreign([...$scope, 'predecessor_id'], 'qrp_prior_fk')->references([...$scope, 'id'])->on('questionnaire_result_publications')->restrictOnDelete();
            $table->foreign(['organization_id', 'published_by'], 'qrp_publisher_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'audience_membership_id'], 'qrp_audience_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'subject_membership_id'], 'qrp_subject_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::withoutForeignKeyConstraints(fn () => Schema::dropIfExists('questionnaire_result_publications'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_questionnaire_targets', function (Blueprint $table): void {
            $table->unique(['organization_id', 'cycle_id', 'launch_id', 'id'], 'rq_target_cycle_launch_unique');
        });
        Schema::table('review_questionnaire_launches', function (Blueprint $table): void {
            $table->unique(['organization_id', 'cycle_id', 'template_version_id', 'id'], 'rq_launch_template_unique');
        });
        Schema::create('questionnaire_moderation_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_id');
            $table->foreignId('cycle_id');
            $table->foreignId('launch_id');
            $table->foreignId('template_version_id');
            $table->foreignId('policy_id');
            $table->foreignId('predecessor_id')->nullable();
            $table->foreignId('moderated_by');
            $table->unsignedInteger('version');
            $table->jsonb('evidence');
            $table->jsonb('scoring');
            $table->string('reason', 500);
            $table->timestampTz('moderated_at');
            $scope = ['organization_id', 'target_id'];
            $policyScope = ['organization_id', 'cycle_id', 'template_version_id', 'policy_id'];
            $table->unique([...$scope, 'version'], 'qms_version_unique');
            $table->unique([...$scope, 'id'], 'qms_identity_unique');
            $table->index([...$scope, 'predecessor_id'], 'qms_predecessor_idx');
            $table->index($policyScope, 'qms_policy_idx');
            $table->index(['organization_id', 'moderated_by'], 'qms_actor_idx');
            $table->foreign(['organization_id', 'cycle_id', 'launch_id', 'target_id'], 'qms_target_fk')->references(['organization_id', 'cycle_id', 'launch_id', 'id'])->on('review_questionnaire_targets')->restrictOnDelete();
            $table->foreign(['organization_id', 'cycle_id', 'template_version_id', 'launch_id'], 'qms_launch_fk')->references(['organization_id', 'cycle_id', 'template_version_id', 'id'])->on('review_questionnaire_launches')->restrictOnDelete();
            $table->foreign($policyScope, 'qms_policy_fk')->references(['organization_id', 'cycle_id', 'template_version_id', 'id'])->on('questionnaire_scoring_policies')->restrictOnDelete();
            $table->foreign(['organization_id', 'moderated_by'], 'qms_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign([...$scope, 'predecessor_id'], 'qms_predecessor_fk')->references([...$scope, 'id'])->on('questionnaire_moderation_snapshots')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_moderation_snapshots');
        Schema::table('review_questionnaire_targets', function (Blueprint $table): void {
            $table->dropUnique('rq_target_cycle_launch_unique');
        });
        Schema::table('review_questionnaire_launches', function (Blueprint $table): void {
            $table->dropUnique('rq_launch_template_unique');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_grants', function (Blueprint $table): void {
            $table->unique(['organization_id', 'id', 'release_id', 'user_id'], 'learning_grant_assessment_identity');
        });
        Schema::create('learning_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('lesson_node_id');
            $table->unsignedInteger('revision');
            $table->string('state', 16);
            $table->string('title', 180);
            $table->string('kind', 16);
            $table->json('definition');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'id', 'release_id', 'lesson_node_id'], 'learning_assessment_identity');
            $table->index(['organization_id', 'release_id', 'lesson_node_id']);
            $table->index(['organization_id', 'lesson_node_id']);
            $table->foreign(['organization_id', 'release_id'], 'learning_assessment_release_fk')->references(['organization_id', 'id'])->on('learning_curriculum_releases')->restrictOnDelete();
            $table->foreign(['organization_id', 'lesson_node_id'], 'learning_assessment_lesson_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        Schema::create('learning_assessment_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('lesson_node_id');
            $table->unsignedInteger('revision');
            $table->json('definition');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'id', 'release_id'], 'learning_version_release_identity');
            $table->unique(['organization_id', 'assessment_id', 'revision'], 'learning_version_revision');
            $table->index(['organization_id', 'assessment_id', 'release_id', 'lesson_node_id'], 'learning_version_assessment_index');
            $table->index(['organization_id', 'release_id', 'lesson_node_id']);
            $table->foreign(['organization_id', 'assessment_id', 'release_id', 'lesson_node_id'], 'learning_version_assessment_fk')->references(['organization_id', 'id', 'release_id', 'lesson_node_id'])->on('learning_assessments')->restrictOnDelete();
        });
        Schema::create('learning_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('version_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('attempt_no');
            $table->string('locale', 24);
            $table->string('state', 20);
            $table->timestampTz('started_at');
            $table->timestampTz('deadline_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->json('answers')->nullable();
            $table->json('draft_answers')->nullable();
            $table->unsignedInteger('draft_revision')->default(0);
            $table->json('marks')->nullable();
            $table->unsignedInteger('score')->nullable();
            $table->boolean('passed')->nullable();
            $table->unsignedBigInteger('graded_by')->nullable();
            $table->text('feedback')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'grant_id', 'version_id', 'attempt_no'], 'learning_attempt_once');
            $table->index(['organization_id', 'grant_id', 'release_id', 'user_id'], 'learning_attempt_grant_index');
            $table->index(['organization_id', 'version_id', 'release_id'], 'learning_attempt_version_index');
            $table->index(['organization_id', 'graded_by']);
            $table->index(['user_id', 'id']);
            $table->index(['organization_id', 'state', 'id']);
            $table->foreign(['organization_id', 'grant_id', 'release_id', 'user_id'], 'learning_attempt_grant_fk')->references(['organization_id', 'id', 'release_id', 'user_id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id', 'release_id'], 'learning_attempt_version_fk')->references(['organization_id', 'id', 'release_id'])->on('learning_assessment_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'graded_by'], 'learning_attempt_grader_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_assessments ADD CONSTRAINT learning_assessment_state_check CHECK (state IN ('draft','published') AND revision>0)");
            DB::statement("ALTER TABLE learning_attempts ADD CONSTRAINT learning_attempt_state_check CHECK (state IN ('started','expired','pending_marking','graded') AND attempt_no>0 AND (score IS NULL OR score BETWEEN 0 AND 10000) AND (state='graded' OR (score IS NULL AND passed IS NULL AND released_at IS NULL)) AND (released_at IS NULL OR score IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_assessments')->exists()) {
            throw new RuntimeException('Assessment history exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_attempts');
        Schema::dropIfExists('learning_assessment_versions');
        Schema::dropIfExists('learning_assessments');
        Schema::table('learning_grants', fn (Blueprint $table) => $table->dropUnique('learning_grant_assessment_identity'));
    }
};

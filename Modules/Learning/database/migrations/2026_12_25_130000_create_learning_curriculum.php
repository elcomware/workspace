<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_curriculum_nodes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_id')->nullable();
            $table->string('kind', 16);
            $table->string('source_locale', 24);
            $table->unsignedInteger('position');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'parent_id', 'position', 'id'], 'learning_nodes_parent_order');
            $table->foreign(['organization_id', 'parent_id'], 'learning_nodes_parent_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        Schema::create('learning_curriculum_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('node_id');
            $table->string('locale', 24);
            $table->string('title', 180);
            $table->text('notes');
            $table->unsignedInteger('revision');
            $table->unsignedInteger('source_revision');
            $table->string('state', 20);
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'node_id', 'locale'], 'learning_translation_locale');
            $table->foreign(['organization_id', 'node_id'], 'learning_translation_node_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        Schema::create('learning_curriculum_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('root_node_id');
            $table->unsignedInteger('revision');
            $table->json('locales');
            $table->json('snapshot');
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'root_node_id', 'revision'], 'learning_release_revision');
            $table->foreign(['organization_id', 'root_node_id'], 'learning_release_root_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_curriculum_nodes ADD CONSTRAINT learning_node_kind_check CHECK (kind IN ('programme', 'course', 'module', 'unit', 'lesson') AND position > 0)");
            DB::statement("ALTER TABLE learning_curriculum_translations ADD CONSTRAINT learning_translation_state_check CHECK (state IN ('draft', 'reviewed', 'needs_review') AND revision > 0 AND source_revision > 0)");
            DB::statement('ALTER TABLE learning_curriculum_releases ADD CONSTRAINT learning_release_revision_check CHECK (revision > 0)');
        }
    }

    public function down(): void
    {
        if (DB::table('learning_curriculum_releases')->exists() || DB::table('learning_curriculum_nodes')->exists()) {
            throw new RuntimeException('Learning history exists; restore a reviewed backup rather than dropping the curriculum.');
        }
        Schema::dropIfExists('learning_curriculum_releases');
        Schema::dropIfExists('learning_curriculum_translations');
        Schema::dropIfExists('learning_curriculum_nodes');
    }
};

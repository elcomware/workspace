<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_lesson_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('node_id');
            $table->text('body');
            $table->unsignedInteger('revision');
            $table->timestampsTz();
            $table->unique(['organization_id', 'grant_id', 'node_id'], 'learning_note_once');
            $table->index(['organization_id', 'grant_id', 'release_id', 'user_id'], 'learning_note_grant_idx');
            $table->index(['organization_id', 'node_id'], 'learning_note_node_idx');
            $table->foreign(['organization_id', 'grant_id', 'release_id', 'user_id'], 'learning_note_grant_fk')->references(['organization_id', 'id', 'release_id', 'user_id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'node_id'], 'learning_note_node_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_lesson_notes ADD CONSTRAINT learning_note_revision_check CHECK (revision > 0 AND octet_length(body) <= 16000)');
        }
    }

    public function down(): void
    {
        if (DB::table('learning_lesson_notes')->exists()) {
            throw new RuntimeException('Private learner notes exist; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_lesson_notes');
    }
};

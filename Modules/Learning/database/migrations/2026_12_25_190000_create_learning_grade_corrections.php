<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_grade_corrections', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedInteger('revision');
            $table->unsignedBigInteger('corrected_by');
            $table->json('marks');
            $table->unsignedInteger('score');
            $table->boolean('passed')->nullable();
            $table->text('feedback');
            $table->string('reason', 1000);
            $table->timestampsTz();
            $table->unique(['organization_id', 'attempt_id', 'revision'], 'learning_grade_correction_revision');
            $table->index(['organization_id', 'corrected_by']);
            $table->foreign(['organization_id', 'attempt_id'], 'learning_grade_correction_attempt_fk')->references(['organization_id', 'id'])->on('learning_attempts')->restrictOnDelete();
            $table->foreign(['organization_id', 'corrected_by'], 'learning_grade_correction_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE learning_grade_corrections ADD CONSTRAINT learning_grade_correction_check CHECK (revision > 0 AND score BETWEEN 0 AND 10000)');
        }
    }

    public function down(): void
    {
        if (DB::table('learning_grade_corrections')->exists()) {
            throw new RuntimeException('Grade correction history exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_grade_corrections');
    }
};

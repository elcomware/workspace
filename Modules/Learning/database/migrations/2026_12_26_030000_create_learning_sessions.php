<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->jsonb('titles');
            $table->date('local_day');
            $table->string('timezone', 64);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('mode', 16);
            $table->string('location', 300)->nullable();
            $table->text('join_url')->nullable();
            $table->string('state', 16)->default('scheduled');
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id', 'offering_id'], 'learning_session_identity');
            $table->index(['organization_id', 'offering_id', 'starts_at', 'id'], 'learning_session_offering_date');
            $table->index(['organization_id', 'local_day', 'id'], 'learning_session_calendar_date');
            $table->index(['organization_id', 'created_by']);
            $table->index(['organization_id', 'cancelled_by']);
            $table->foreign(['organization_id', 'offering_id'], 'learning_session_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'created_by'], 'learning_session_creator_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'cancelled_by'], 'learning_session_cancel_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('learning_session_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('learner_user_id');
            $table->unsignedBigInteger('recorded_by');
            $table->unsignedInteger('revision');
            $table->string('status', 16);
            $table->string('reason', 500)->nullable();
            $table->timestampTz('created_at');
            $table->unique(['organization_id', 'session_id', 'grant_id', 'revision'], 'learning_attendance_revision');
            $table->index(['organization_id', 'session_id', 'offering_id'], 'learning_attendance_session_idx');
            $table->index(['organization_id', 'grant_id', 'offering_id', 'learner_user_id'], 'learning_attendance_grant_idx');
            $table->index(['organization_id', 'recorded_by']);
            $table->foreign(['organization_id', 'session_id', 'offering_id'], 'learning_attendance_session_fk')->references(['organization_id', 'id', 'offering_id'])->on('learning_sessions')->restrictOnDelete();
            $table->foreign(['organization_id', 'grant_id', 'offering_id', 'learner_user_id'], 'learning_attendance_grant_fk')->references(['organization_id', 'id', 'offering_id', 'user_id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'learning_attendance_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_sessions ADD CONSTRAINT learning_session_check CHECK (starts_at < ends_at AND revision > 0 AND state IN ('scheduled','cancelled') AND mode IN ('online','in_person') AND jsonb_typeof(titles) = 'object' AND ((mode = 'online' AND join_url IS NOT NULL AND location IS NULL) OR (mode = 'in_person' AND location IS NOT NULL AND join_url IS NULL)))");
            DB::statement("ALTER TABLE learning_session_attendance ADD CONSTRAINT learning_attendance_check CHECK (revision > 0 AND status IN ('attended','absent','excused') AND (revision = 1 OR reason IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_session_attendance');
        Schema::dropIfExists('learning_sessions');
    }
};

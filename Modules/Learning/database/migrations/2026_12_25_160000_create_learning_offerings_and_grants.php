<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_offerings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('course_node_id');
            $table->string('public_key', 26)->unique();
            $table->string('locale', 24);
            $table->string('title', 180);
            $table->string('mode', 16);
            $table->string('state', 16)->default('draft');
            $table->unsignedInteger('capacity')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'id', 'release_id'], 'learning_offering_release_identity');
            $table->index(['organization_id', 'release_id']);
            $table->index(['organization_id', 'course_node_id']);
            $table->index(['organization_id', 'state', 'id']);
            $table->foreign(['organization_id', 'release_id'], 'learning_offering_release_fk')->references(['organization_id', 'id'])->on('learning_curriculum_releases')->restrictOnDelete();
            $table->foreign(['organization_id', 'course_node_id'], 'learning_offering_course_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
        Schema::create('learning_registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('state', 16)->default('requested');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id', 'offering_id', 'user_id'], 'learning_registration_identity');
            $table->unique(['organization_id', 'offering_id', 'user_id'], 'learning_registration_once');
            $table->index(['organization_id', 'offering_id', 'state', 'id'], 'learning_registration_queue');
            $table->index(['organization_id', 'decided_by']);
            $table->index('user_id');
            $table->foreign(['organization_id', 'offering_id'], 'learning_registration_offering_fk')->references(['organization_id', 'id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'decided_by'], 'learning_registration_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('learning_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('registration_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('state', 16)->default('active');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'registration_id'], 'learning_grant_once');
            $table->index(['organization_id', 'registration_id', 'offering_id', 'user_id'], 'learning_grant_registration_index');
            $table->index(['organization_id', 'offering_id', 'release_id'], 'learning_grant_offering_index');
            $table->index(['user_id', 'state', 'id']);
            $table->foreign(['organization_id', 'offering_id', 'release_id'], 'learning_grant_offering_fk')->references(['organization_id', 'id', 'release_id'])->on('learning_offerings')->restrictOnDelete();
            $table->foreign(['organization_id', 'registration_id', 'offering_id', 'user_id'], 'learning_grant_registration_fk')->references(['organization_id', 'id', 'offering_id', 'user_id'])->on('learning_registrations')->restrictOnDelete();
        });
        Schema::create('learning_grant_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('from_state', 16);
            $table->string('to_state', 16);
            $table->string('reason', 500);
            $table->timestampTz('created_at');
            $table->index(['organization_id', 'grant_id', 'id']);
            $table->index(['organization_id', 'actor_id']);
            $table->foreign(['organization_id', 'grant_id'], 'learning_event_grant_fk')->references(['organization_id', 'id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'actor_id'], 'learning_event_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_offerings ADD CONSTRAINT learning_offering_state_check CHECK (state IN ('draft','open','closed') AND mode IN ('self_paced','cohort') AND (capacity IS NULL OR capacity>0) AND (starts_at IS NULL OR ends_at IS NULL OR starts_at<ends_at) AND (mode<>'cohort' OR (capacity IS NOT NULL AND starts_at IS NOT NULL AND ends_at IS NOT NULL)))");
            DB::statement("ALTER TABLE learning_registrations ADD CONSTRAINT learning_registration_state_check CHECK (state IN ('requested','approved','rejected'))");
            DB::statement("ALTER TABLE learning_grants ADD CONSTRAINT learning_grant_state_check CHECK (state IN ('active','suspended','revoked') AND (ends_at IS NULL OR starts_at<ends_at))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_offerings')->exists()) {
            throw new RuntimeException('Learning offering history exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_grant_events');
        Schema::dropIfExists('learning_grants');
        Schema::dropIfExists('learning_registrations');
        Schema::dropIfExists('learning_offerings');
    }
};

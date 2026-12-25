<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_completion_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('offering_id');
            $table->unsignedBigInteger('release_id');
            $table->string('rule', 20);
            $table->json('requirements')->nullable();
            $table->timestampTz('frozen_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'offering_id'], 'learning_completion_policy_once');
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'offering_id', 'release_id']);
            $table->foreign(['organization_id', 'offering_id', 'release_id'], 'learning_completion_policy_offering_fk')->references(['organization_id', 'id', 'release_id'])->on('learning_offerings')->restrictOnDelete();
        });
        Schema::create('learning_completion_records', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('policy_id');
            $table->unsignedBigInteger('recorded_by');
            $table->ulid('reference')->unique();
            $table->string('locale', 24);
            $table->string('issuer_name', 255);
            $table->string('learner_name', 255);
            $table->string('course_title', 255);
            $table->json('evidence');
            $table->timestampTz('recorded_at');
            $table->timestampsTz();
            $table->unique(['organization_id', 'grant_id'], 'learning_completion_record_once');
            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'grant_id', 'release_id', 'user_id']);
            $table->index(['organization_id', 'policy_id']);
            $table->index(['organization_id', 'recorded_by']);
            $table->index(['user_id', 'id']);
            $table->foreign(['organization_id', 'grant_id', 'release_id', 'user_id'], 'learning_completion_record_grant_fk')->references(['organization_id', 'id', 'release_id', 'user_id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'policy_id'], 'learning_completion_record_policy_fk')->references(['organization_id', 'id'])->on('learning_completion_policies')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'learning_completion_record_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE learning_completion_policies ADD CONSTRAINT learning_completion_rule_check CHECK (rule IN ('lessons','summative') AND ((frozen_at IS NULL AND requirements IS NULL) OR (frozen_at IS NOT NULL AND requirements IS NOT NULL)))");
        }
    }

    public function down(): void
    {
        if (DB::table('learning_completion_records')->exists() || DB::table('learning_completion_policies')->exists()) {
            throw new RuntimeException('Learning completion evidence exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_completion_records');
        Schema::dropIfExists('learning_completion_policies');
    }
};

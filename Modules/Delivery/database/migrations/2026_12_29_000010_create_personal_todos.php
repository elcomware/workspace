<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_todo_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_membership_id');
            $table->string('title', 180);
            $table->text('notes')->nullable();
            $table->foreignId('project_id')->nullable();
            // Optional Strategy reference is resolved by the current owner-aware contract.
            // No cross-module FK: Strategy can be disabled without breaking personal work.
            $table->unsignedBigInteger('contribution_id')->nullable();
            $table->date('anchor_on');
            $table->string('timezone', 64);
            $table->string('start_local', 5)->nullable();
            $table->string('end_local', 5)->nullable();
            $table->json('rule');
            $table->date('next_scan_on')->nullable();
            $table->unsignedInteger('emitted_count')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id'], 'todo_series_org_id');
            $table->unique(['organization_id', 'owner_membership_id', 'id'], 'todo_series_owner_id');
            $table->index(['archived_at', 'next_scan_on', 'id'], 'todo_series_scan');
            foreach (['owner_membership_id' => 'memberships', 'project_id' => 'projects'] as $field => $target) {
                $table->index(['organization_id', $field], 'todo_series_'.$field.'_idx');
                $table->foreign(['organization_id', $field], 'todo_series_'.$field.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('personal_todo_occurrences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('owner_membership_id');
            $table->foreignId('series_id');
            $table->date('occurrence_on');
            $table->date('due_on');
            $table->string('title', 180);
            $table->text('notes')->nullable();
            $table->foreignId('project_id')->nullable();
            // Optional Strategy reference is resolved by the current owner-aware contract.
            // No cross-module FK: Strategy can be disabled without breaking personal work.
            $table->unsignedBigInteger('contribution_id')->nullable();
            $table->string('timezone', 64);
            $table->string('start_local', 5)->nullable();
            $table->string('end_local', 5)->nullable();
            $table->timestampTz('start_at')->nullable();
            $table->timestampTz('end_at')->nullable();
            $table->boolean('timing_adjusted')->default(false);
            $table->string('status', 20)->default('todo');
            $table->timestampTz('completed_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('series_version');
            $table->boolean('overridden')->default(false);
            $table->timestampsTz();
            $table->unique(['organization_id', 'id'], 'todo_occ_org_id');
            $table->unique(['organization_id', 'series_id', 'occurrence_on'], 'todo_occ_identity');
            $table->index(['organization_id', 'owner_membership_id', 'series_id'], 'todo_occ_series_idx');
            $table->index(['organization_id', 'owner_membership_id', 'due_on', 'id'], 'todo_occ_owner_due');
            $table->index(['organization_id', 'owner_membership_id', 'status', 'due_on', 'id'], 'todo_occ_owner_status');
            $table->foreign(['organization_id', 'owner_membership_id', 'series_id'], 'todo_occ_series_fk')->references(['organization_id', 'owner_membership_id', 'id'])->on('personal_todo_series')->restrictOnDelete();
            foreach (['owner_membership_id' => 'memberships', 'project_id' => 'projects'] as $field => $target) {
                $table->index(['organization_id', $field], 'todo_occ_'.$field.'_idx');
                $table->foreign(['organization_id', $field], 'todo_occ_'.$field.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE personal_todo_series ADD CONSTRAINT todo_series_rule_check CHECK (version > 0 AND emitted_count >= 0 AND (start_local IS NULL AND end_local IS NULL OR start_local IS NOT NULL AND end_local IS NOT NULL AND start_local < end_local))');
            DB::statement("ALTER TABLE personal_todo_occurrences ADD CONSTRAINT todo_occ_state_check CHECK (version > 0 AND series_version > 0 AND status IN ('todo','in_progress','done','skipped','cancelled') AND ((status = 'done' AND completed_at IS NOT NULL) OR (status <> 'done' AND completed_at IS NULL)) AND (start_at IS NULL AND end_at IS NULL OR start_at IS NOT NULL AND end_at IS NOT NULL AND start_at < end_at))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_todo_occurrences');
        Schema::dropIfExists('personal_todo_series');
    }
};

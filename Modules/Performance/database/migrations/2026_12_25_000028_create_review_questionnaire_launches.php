<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_cycles', fn (Blueprint $table) => $table->string('workflow', 24)->default('legacy'));
        Schema::create('review_questionnaire_launches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id');
            $table->foreignId('roster_id');
            $table->foreignId('template_version_id');
            $table->foreignId('launched_by');
            $table->timestampTz('launched_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'rq_launch_org_unique');
            $table->unique(['organization_id', 'cycle_id', 'id'], 'rq_launch_cycle_unique');
            $table->unique(['organization_id', 'cycle_id', 'roster_id'], 'rq_launch_roster_unique');
            foreach (['cycle_id' => 'review_cycles', 'roster_id' => 'review_roster_proposals', 'template_version_id' => 'review_template_versions', 'launched_by' => 'memberships'] as $col => $target) {
                $table->index(['organization_id', $col], 'rq_launch_'.$col.'_idx');
                $table->foreign(['organization_id', $col], 'rq_launch_'.$col.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('review_questionnaire_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id');
            $table->foreignId('launch_id');
            $table->string('subject_kind', 24);
            $table->string('subject_key', 80);
            $table->foreignId('employee_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->foreignId('unit_id')->nullable();
            $table->unique(['organization_id', 'id'], 'rq_target_org_unique');
            $table->unique(['organization_id', 'cycle_id', 'subject_key'], 'rq_target_subject_unique');
            $table->index(['organization_id', 'cycle_id', 'launch_id'], 'rq_target_launch_idx');
            $table->foreign(['organization_id', 'cycle_id', 'launch_id'], 'rq_target_launch_fk')->references(['organization_id', 'cycle_id', 'id'])->on('review_questionnaire_launches')->restrictOnDelete();
            foreach (['employee_id' => 'employees', 'team_id' => 'teams', 'unit_id' => 'units'] as $col => $target) {
                $table->index(['organization_id', $col], 'rq_target_'.$col.'_idx');
                $table->foreign(['organization_id', $col], 'rq_target_'.$col.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('review_questionnaire_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('target_id');
            $table->string('role', 16);
            $table->foreignId('reviewer_employee_id');
            $table->foreignId('reviewer_membership_id');
            $table->decimal('performance_weight', 7, 4);
            $table->decimal('development_weight', 7, 4);
            $table->timestampTz('assigned_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'rq_assignment_org_unique');
            $table->unique(['organization_id', 'id', 'reviewer_membership_id'], 'rq_assignment_owner_unique');
            $table->unique(['organization_id', 'target_id', 'role'], 'rq_assignment_role_unique');
            $table->unique(['organization_id', 'target_id', 'reviewer_membership_id'], 'rq_assignment_person_unique');
            foreach (['target_id' => 'review_questionnaire_targets', 'reviewer_employee_id' => 'employees', 'reviewer_membership_id' => 'memberships'] as $col => $target) {
                $table->index(['organization_id', $col], 'rq_assignment_'.$col.'_idx');
                $table->foreign(['organization_id', $col], 'rq_assignment_'.$col.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('review_questionnaire_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignment_id');
            $table->foreignId('submitted_by');
            $table->jsonb('answers');
            $table->timestampTz('submitted_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'rq_submission_org_unique');
            $table->unique(['organization_id', 'assignment_id'], 'rq_submission_assignment_unique');
            $table->index(['organization_id', 'assignment_id', 'submitted_by'], 'rq_submission_owner_idx');
            $table->foreign(['organization_id', 'assignment_id', 'submitted_by'], 'rq_submission_owner_fk')->references(['organization_id', 'id', 'reviewer_membership_id'])->on('review_questionnaire_assignments')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE review_cycles ADD CONSTRAINT review_cycles_workflow_check CHECK (workflow IN ('legacy','questionnaire'))");
            DB::statement("ALTER TABLE review_questionnaire_targets ADD CONSTRAINT rq_target_subject_check CHECK ((subject_kind = 'employee' AND employee_id IS NOT NULL AND team_id IS NULL AND unit_id IS NULL AND subject_key = 'employee:' || employee_id) OR (subject_kind = 'team' AND team_id IS NOT NULL AND employee_id IS NULL AND unit_id IS NULL AND subject_key = 'team:' || team_id) OR (subject_kind = 'unit' AND unit_id IS NOT NULL AND employee_id IS NULL AND team_id IS NULL AND subject_key = 'unit:' || unit_id) OR (subject_kind = 'organization' AND employee_id IS NULL AND team_id IS NULL AND unit_id IS NULL AND subject_key = 'organization'))");
            DB::statement("ALTER TABLE review_questionnaire_assignments ADD CONSTRAINT rq_assignment_role_check CHECK (role IN ('self','peer','manager') AND performance_weight BETWEEN 0 AND 100 AND development_weight BETWEEN 0 AND 100)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_questionnaire_submissions');
        Schema::dropIfExists('review_questionnaire_assignments');
        Schema::dropIfExists('review_questionnaire_targets');
        Schema::dropIfExists('review_questionnaire_launches');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE review_cycles DROP CONSTRAINT review_cycles_workflow_check');
        }
        Schema::table('review_cycles', fn (Blueprint $table) => $table->dropColumn('workflow'));
    }
};

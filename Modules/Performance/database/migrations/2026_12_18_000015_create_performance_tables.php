<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->foreignId('annual_plan_id');
            $table->date('starts');
            $table->date('ends');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'annual_plan_id']);
            $table->foreign(['organization_id', 'annual_plan_id'])->references(['organization_id', 'id'])->on('annual_plans')->restrictOnDelete();
        });

        Schema::create('rating_bands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id');
            $table->string('label', 80);
            $table->decimal('minimum', 20, 6);
            $table->decimal('maximum', 20, 6);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'cycle_id', 'id']);
            $table->index(['organization_id', 'cycle_id']);
            $table->foreign(['organization_id', 'cycle_id'])->references(['organization_id', 'id'])->on('review_cycles')->restrictOnDelete();
        });

        Schema::create('appraisals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id');
            $table->foreignId('employee_id');
            $table->foreignId('manager_id');
            $table->string('status', 24);
            $table->decimal('final_score', 20, 6)->nullable();
            $table->foreignId('band_id')->nullable();
            $table->foreignId('approval_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'cycle_id', 'employee_id'], 'appraisals_unique');
            $table->index(['organization_id', 'employee_id']);
            $table->index(['organization_id', 'manager_id']);
            $table->index(['organization_id', 'band_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->foreign(['organization_id', 'cycle_id'])->references(['organization_id', 'id'])->on('review_cycles')->restrictOnDelete();
            $table->foreign(['organization_id', 'employee_id'], 'appraisals_employee_fk')->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'manager_id'], 'appraisals_manager_fk')->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'band_id'], 'appraisals_band_fk')->references(['organization_id', 'id'])->on('rating_bands')->restrictOnDelete();
            $table->foreign(['organization_id', 'cycle_id', 'band_id'], 'appraisals_cycle_band_fk')->references(['organization_id', 'cycle_id', 'id'])->on('rating_bands')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
        });

        Schema::create('employee_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('appraisal_id');
            $table->foreignId('indicator_id');
            $table->string('title', 200);
            $table->decimal('target', 20, 6);
            $table->decimal('actual', 20, 6)->nullable();
            $table->decimal('weight', 7, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'appraisal_id']);
            $table->index(['organization_id', 'indicator_id']);
            $table->foreign(['organization_id', 'appraisal_id'])->references(['organization_id', 'id'])->on('appraisals')->restrictOnDelete();
            $table->foreign(['organization_id', 'indicator_id'])->references(['organization_id', 'id'])->on('indicators')->restrictOnDelete();
        });

        Schema::create('goal_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('goal_id');
            $table->foreignId('file_id');
            $table->foreignId('submitted_by');
            $table->text('comment')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'goal_id']);
            $table->index(['organization_id', 'file_id']);
            $table->index(['organization_id', 'submitted_by']);
            $table->foreign(['organization_id', 'goal_id'])->references(['organization_id', 'id'])->on('employee_goals')->restrictOnDelete();
            $table->foreign(['organization_id', 'file_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
            $table->foreign(['organization_id', 'submitted_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('evaluations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('appraisal_id');
            $table->foreignId('reviewer_id');
            $table->string('perspective', 24);
            $table->decimal('weight', 7, 4);
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'appraisal_id', 'reviewer_id', 'perspective'], 'evaluations_unique');
            $table->index(['organization_id', 'reviewer_id']);
            $table->foreign(['organization_id', 'appraisal_id'])->references(['organization_id', 'id'])->on('appraisals')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
        });

        Schema::create('goal_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('evaluation_id');
            $table->foreignId('goal_id');
            $table->decimal('score', 20, 6);
            $table->text('feedback');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'evaluation_id', 'goal_id'], 'goal_scores_unique');
            $table->index(['organization_id', 'goal_id']);
            $table->foreign(['organization_id', 'evaluation_id'])->references(['organization_id', 'id'])->on('evaluations')->restrictOnDelete();
            $table->foreign(['organization_id', 'goal_id'])->references(['organization_id', 'id'])->on('employee_goals')->restrictOnDelete();
        });

        Schema::create('review_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('appraisal_id');
            $table->foreignId('decided_by');
            $table->decimal('previous_score', 20, 6)->nullable();
            $table->decimal('new_score', 20, 6);
            $table->text('reason');
            $table->foreignId('evidence_id')->nullable();
            $table->decimal('bonus', 20, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->text('development_plan')->nullable();
            $table->foreignId('letter_id')->nullable();
            $table->timestampTz('decided_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'appraisal_id']);
            $table->index(['organization_id', 'decided_by']);
            $table->index(['organization_id', 'evidence_id']);
            $table->index(['organization_id', 'letter_id']);
            $table->foreign(['organization_id', 'appraisal_id'])->references(['organization_id', 'id'])->on('appraisals')->restrictOnDelete();
            $table->foreign(['organization_id', 'decided_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
            $table->foreign(['organization_id', 'letter_id'])->references(['organization_id', 'id'])->on('document_versions')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE review_cycles ADD CONSTRAINT review_cycles_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE rating_bands ADD CONSTRAINT rating_bands_range_check CHECK (maximum >= minimum)');
            DB::statement('ALTER TABLE employee_goals ADD CONSTRAINT employee_goals_weight_check CHECK (weight BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE evaluations ADD CONSTRAINT evaluations_weight_check CHECK (weight BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE review_decisions ADD CONSTRAINT review_decisions_bonus_currency_check CHECK ((bonus IS NULL) = (currency IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_decisions');
        Schema::dropIfExists('goal_scores');
        Schema::dropIfExists('evaluations');
        Schema::dropIfExists('goal_evidence');
        Schema::dropIfExists('employee_goals');
        Schema::dropIfExists('appraisals');
        Schema::dropIfExists('rating_bands');
        Schema::dropIfExists('review_cycles');
    }
};

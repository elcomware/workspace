<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_id');
            $table->string('title', 120);
            $table->string('grade', 40);
            $table->foreignId('reports_to_id')->nullable();
            $table->text('description');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'reports_to_id']);
            $table->foreign(['organization_id', 'unit_id'])->references(['organization_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['organization_id', 'reports_to_id'])->references(['organization_id', 'id'])->on('positions')->restrictOnDelete();
        });

        Schema::create('vacancies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('position_id');
            $table->foreignId('owner_id');
            $table->timestampTz('opens_at');
            $table->timestampTz('closes_at')->nullable();
            $table->string('status', 24);
            $table->foreignId('publication_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'position_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->index(['organization_id', 'publication_id']);
            $table->foreign(['organization_id', 'position_id'])->references(['organization_id', 'id'])->on('positions')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'publication_id'])->references(['organization_id', 'id'])->on('page_versions')->restrictOnDelete();
        });

        Schema::create('hiring_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('vacancy_id');
            $table->string('name', 96);
            $table->integer('position');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'vacancy_id', 'id']);
            $table->unique(['organization_id', 'vacancy_id', 'position']);
            $table->foreign(['organization_id', 'vacancy_id'])->references(['organization_id', 'id'])->on('vacancies')->restrictOnDelete();
        });

        Schema::create('candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('full_name', 160);
            $table->string('email', 254);
            $table->string('phone', 32)->nullable();
            $table->timestampTz('consent_at')->nullable();
            $table->date('retain_until');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
        });

        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('vacancy_id');
            $table->foreignId('candidate_id');
            $table->foreignId('stage_id');
            $table->foreignId('cv_id')->nullable();
            $table->timestampTz('applied_at');
            $table->string('outcome', 32)->nullable();
            $table->foreignId('decision_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'vacancy_id', 'candidate_id']);
            $table->index(['organization_id', 'candidate_id']);
            $table->index(['organization_id', 'stage_id']);
            $table->index(['organization_id', 'cv_id']);
            $table->index(['organization_id', 'decision_id']);
            $table->foreign(['organization_id', 'vacancy_id'])->references(['organization_id', 'id'])->on('vacancies')->restrictOnDelete();
            $table->foreign(['organization_id', 'candidate_id'])->references(['organization_id', 'id'])->on('candidates')->restrictOnDelete();
            $table->foreign(['organization_id', 'stage_id'], 'applications_stage_fk')->references(['organization_id', 'id'])->on('hiring_stages')->restrictOnDelete();
            $table->foreign(['organization_id', 'vacancy_id', 'stage_id'], 'applications_vacancy_stage_fk')->references(['organization_id', 'vacancy_id', 'id'])->on('hiring_stages')->restrictOnDelete();
            $table->foreign(['organization_id', 'cv_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
            $table->foreign(['organization_id', 'decision_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
        });

        Schema::create('interviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id');
            $table->foreignId('stage_id');
            $table->timestampTz('scheduled_at');
            $table->string('status', 24);
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'application_id']);
            $table->index(['organization_id', 'stage_id']);
            $table->foreign(['organization_id', 'application_id'])->references(['organization_id', 'id'])->on('applications')->restrictOnDelete();
            $table->foreign(['organization_id', 'stage_id'])->references(['organization_id', 'id'])->on('hiring_stages')->restrictOnDelete();
        });

        Schema::create('criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('stage_id');
            $table->string('name', 160);
            $table->decimal('weight', 7, 4);
            $table->decimal('max_score', 20, 6);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'stage_id']);
            $table->foreign(['organization_id', 'stage_id'])->references(['organization_id', 'id'])->on('hiring_stages')->restrictOnDelete();
        });

        Schema::create('interview_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('interview_id');
            $table->foreignId('criterion_id');
            $table->foreignId('reviewer_id');
            $table->decimal('score', 20, 6);
            $table->text('notes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'interview_id', 'criterion_id', 'reviewer_id'], 'interview_scores_unique');
            $table->index(['organization_id', 'criterion_id']);
            $table->index(['organization_id', 'reviewer_id']);
            $table->foreign(['organization_id', 'interview_id'])->references(['organization_id', 'id'])->on('interviews')->restrictOnDelete();
            $table->foreign(['organization_id', 'criterion_id'])->references(['organization_id', 'id'])->on('criteria')->restrictOnDelete();
            $table->foreign(['organization_id', 'reviewer_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('job_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id');
            $table->foreignId('letter_id');
            $table->timestampTz('issued_at');
            $table->date('expires_on');
            $table->timestampTz('accepted_at')->nullable();
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'application_id']);
            $table->index(['organization_id', 'letter_id']);
            $table->foreign(['organization_id', 'application_id'])->references(['organization_id', 'id'])->on('applications')->restrictOnDelete();
            $table->foreign(['organization_id', 'letter_id'])->references(['organization_id', 'id'])->on('document_versions')->restrictOnDelete();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->nullable();
            $table->foreignId('hire_offer_id')->nullable();
            $table->string('staff_no', 48);
            $table->string('legal_name', 160);
            $table->foreignId('manager_id')->nullable();
            $table->foreignId('location_id');
            $table->date('hired_on');
            $table->date('left_on')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'staff_no']);
            $table->unique(['organization_id', 'member_id']);
            $table->unique(['organization_id', 'hire_offer_id']);
            $table->index(['organization_id', 'manager_id']);
            $table->index(['organization_id', 'location_id']);
            $table->foreign(['organization_id', 'member_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'hire_offer_id'])->references(['organization_id', 'id'])->on('job_offers')->restrictOnDelete();
            $table->foreign(['organization_id', 'manager_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'location_id'])->references(['organization_id', 'id'])->on('locations')->restrictOnDelete();
        });

        Schema::create('employment_contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id');
            $table->foreignId('position_id');
            $table->string('category', 40);
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->decimal('base_pay', 20, 4);
            $table->string('frequency', 24);
            $table->char('currency', 3);
            $table->foreignId('signed_copy_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'employee_id']);
            $table->index(['organization_id', 'position_id']);
            $table->index(['organization_id', 'signed_copy_id']);
            $table->foreign(['organization_id', 'employee_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'position_id'])->references(['organization_id', 'id'])->on('positions')->restrictOnDelete();
            $table->foreign(['organization_id', 'signed_copy_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
        });

        Schema::create('onboarding_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id');
            $table->foreignId('owner_id');
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'employee_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'employee_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('onboarding_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id');
            $table->foreignId('owner_id');
            $table->string('title', 180);
            $table->date('due_on');
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('evidence_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'plan_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->index(['organization_id', 'evidence_id']);
            $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('onboarding_plans')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
        });

        Schema::create('leave_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->boolean('paid');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('leave_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id');
            $table->foreignId('leave_type_id');
            $table->smallInteger('year');
            $table->decimal('granted', 20, 6);
            $table->decimal('carried', 20, 6);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'employee_id', 'leave_type_id', 'year'], 'leave_balances_unique');
            $table->index(['organization_id', 'leave_type_id']);
            $table->foreign(['organization_id', 'employee_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'leave_type_id'])->references(['organization_id', 'id'])->on('leave_types')->restrictOnDelete();
        });

        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id');
            $table->foreignId('leave_type_id');
            $table->date('starts');
            $table->date('ends');
            $table->decimal('days', 20, 6);
            $table->foreignId('approval_id');
            $table->foreignId('letter_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'employee_id']);
            $table->index(['organization_id', 'leave_type_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->index(['organization_id', 'letter_id']);
            $table->foreign(['organization_id', 'employee_id'])->references(['organization_id', 'id'])->on('employees')->restrictOnDelete();
            $table->foreign(['organization_id', 'leave_type_id'])->references(['organization_id', 'id'])->on('leave_types')->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])->references(['organization_id', 'id'])->on('approval_requests')->restrictOnDelete();
            $table->foreign(['organization_id', 'letter_id'])->references(['organization_id', 'id'])->on('document_versions')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE positions ADD CONSTRAINT positions_not_self_check CHECK (reports_to_id IS NULL OR reports_to_id <> id)');
            DB::statement('ALTER TABLE criteria ADD CONSTRAINT criteria_weight_check CHECK (weight BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_not_self_manager_check CHECK (manager_id IS NULL OR manager_id <> id)');
            DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE onboarding_plans ADD CONSTRAINT onboarding_plans_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE leave_requests ADD CONSTRAINT leave_requests_dates_check CHECK (ends >= starts)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_balances');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('onboarding_tasks');
        Schema::dropIfExists('onboarding_plans');
        Schema::dropIfExists('employment_contracts');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('job_offers');
        Schema::dropIfExists('interview_scores');
        Schema::dropIfExists('criteria');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('hiring_stages');
        Schema::dropIfExists('vacancies');
        Schema::dropIfExists('positions');
    }
};

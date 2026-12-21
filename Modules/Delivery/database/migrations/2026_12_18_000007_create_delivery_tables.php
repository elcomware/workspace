<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('account_id');
            $table->foreignId('contract_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 180);
            $table->foreignId('manager_id');
            $table->string('status', 24);
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->char('currency', 3);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->unique(['organization_id', 'account_id', 'id']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'contract_id']);
            $table->index(['organization_id', 'manager_id']);

            $table->foreign(['organization_id', 'account_id'])
                ->references(['organization_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'contract_id'], 'projects_contract_fk')
                ->references(['organization_id', 'id'])
                ->on('contracts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id', 'contract_id'], 'projects_account_contract_fk')
                ->references(['organization_id', 'account_id', 'id'])
                ->on('contracts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'manager_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('member_id');
            $table->foreignId('role_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'member_id', 'role_id'], 'project_members_unique');
            $table->index(['organization_id', 'member_id']);
            $table->index(['organization_id', 'role_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'role_id'])
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
        });

        Schema::create('project_baselines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->integer('revision');
            $table->decimal('budget', 20, 4);
            $table->date('target_finish');
            $table->decimal('quality_target', 7, 4);
            $table->foreignId('approval_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'revision']);
            $table->index(['organization_id', 'approval_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });

        Schema::create('project_forecasts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('baseline_id');
            $table->date('measured_on');
            $table->decimal('estimated_cost', 20, 4);
            $table->date('estimated_finish');
            $table->decimal('quality_score', 7, 4);
            $table->text('explanation');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'baseline_id', 'measured_on']);

            $table->foreign(['organization_id', 'baseline_id'])
                ->references(['organization_id', 'id'])
                ->on('project_baselines')
                ->restrictOnDelete();
        });

        Schema::create('project_phases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->string('name', 96);
            $table->integer('position');
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'position']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        });

        Schema::create('control_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
        });

        Schema::create('control_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('phase_id');
            $table->foreignId('domain_id');
            $table->foreignId('owner_id');
            $table->string('status', 24);
            $table->text('findings')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'phase_id', 'domain_id']);
            $table->index(['organization_id', 'domain_id']);
            $table->index(['organization_id', 'owner_id']);

            $table->foreign(['organization_id', 'phase_id'])
                ->references(['organization_id', 'id'])
                ->on('project_phases')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'domain_id'])
                ->references(['organization_id', 'id'])
                ->on('control_domains')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('sprints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->integer('number');
            $table->string('goal', 500);
            $table->date('starts');
            $table->date('ends');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'number']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        });

        Schema::create('board_columns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->string('name', 64);
            $table->integer('position');
            $table->integer('wip_limit')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'position']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('phase_id')->nullable();
            $table->foreignId('sprint_id')->nullable();
            $table->foreignId('column_id');
            $table->foreignId('parent_id')->nullable();
            $table->string('title', 220);
            $table->text('description')->nullable();
            $table->foreignId('assignee_id')->nullable();
            $table->smallInteger('priority');
            $table->smallInteger('points')->nullable();
            $table->date('starts')->nullable();
            $table->date('ends')->nullable();
            $table->integer('position');
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'phase_id']);
            $table->index(['organization_id', 'sprint_id']);
            $table->index(['organization_id', 'column_id']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'assignee_id']);
            $table->index(['organization_id', 'project_id', 'column_id', 'position'], 'task_board');

            $table->foreign(['organization_id', 'project_id'], 'tasks_project_fk')
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'phase_id'], 'tasks_phase_fk')
                ->references(['organization_id', 'id'])
                ->on('project_phases')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id', 'phase_id'], 'tasks_project_phase_fk')
                ->references(['organization_id', 'project_id', 'id'])
                ->on('project_phases')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'sprint_id'], 'tasks_sprint_fk')
                ->references(['organization_id', 'id'])
                ->on('sprints')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id', 'sprint_id'], 'tasks_project_sprint_fk')
                ->references(['organization_id', 'project_id', 'id'])
                ->on('sprints')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'column_id'], 'tasks_column_fk')
                ->references(['organization_id', 'id'])
                ->on('board_columns')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id', 'column_id'], 'tasks_project_column_fk')
                ->references(['organization_id', 'project_id', 'id'])
                ->on('board_columns')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_id'], 'tasks_parent_fk')
                ->references(['organization_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id', 'parent_id'], 'tasks_project_parent_fk')
                ->references(['organization_id', 'project_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'assignee_id'], 'tasks_assignee_fk')
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('task_dependencies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id');
            $table->foreignId('predecessor_id');
            $table->integer('lag_days');
            $table->char('dependency_type', 2);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'task_id', 'predecessor_id']);
            $table->index(['organization_id', 'predecessor_id']);

            $table->foreign(['organization_id', 'task_id'])
                ->references(['organization_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'predecessor_id'])
                ->references(['organization_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
        });

        Schema::create('time_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('task_id');
            $table->foreignId('member_id');
            $table->date('worked_on');
            $table->integer('minutes');
            $table->boolean('billable');
            $table->foreignId('approval_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'task_id']);
            $table->index(['organization_id', 'member_id']);
            $table->index(['organization_id', 'approval_id']);

            $table->foreign(['organization_id', 'task_id'])
                ->references(['organization_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });

        Schema::create('project_risks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('owner_id');
            $table->text('description');
            $table->smallInteger('likelihood');
            $table->smallInteger('impact');
            $table->text('response');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'owner_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('raised_by');
            $table->text('details');
            $table->decimal('cost_delta', 20, 4);
            $table->integer('days_delta');
            $table->foreignId('approval_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'raised_by']);
            $table->index(['organization_id', 'approval_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'raised_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });

        Schema::create('deliverables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('output_id')->nullable();
            $table->string('title', 180);
            $table->date('due_on');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'output_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'output_id'])
                ->references(['organization_id', 'id'])
                ->on('offer_outputs')
                ->restrictOnDelete();
        });

        Schema::create('deliverable_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('deliverable_id');
            $table->integer('revision');
            $table->foreignId('file_id');
            $table->foreignId('published_by');
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'deliverable_id', 'revision']);
            $table->index(['organization_id', 'file_id']);
            $table->index(['organization_id', 'published_by']);

            $table->foreign(['organization_id', 'deliverable_id'])
                ->references(['organization_id', 'id'])
                ->on('deliverables')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'file_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'published_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE projects ADD CONSTRAINT projects_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE project_baselines ADD CONSTRAINT project_baselines_quality_check CHECK (quality_target BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE project_forecasts ADD CONSTRAINT project_forecasts_quality_check CHECK (quality_score BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE project_phases ADD CONSTRAINT project_phases_dates_check CHECK (ends IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE sprints ADD CONSTRAINT sprints_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_not_self_parent_check CHECK (parent_id IS NULL OR parent_id <> id)');
            DB::statement('ALTER TABLE tasks ADD CONSTRAINT tasks_dates_check CHECK (ends IS NULL OR starts IS NULL OR ends >= starts)');
            DB::statement('ALTER TABLE task_dependencies ADD CONSTRAINT task_dependencies_not_self_check CHECK (task_id <> predecessor_id)');
            DB::statement('ALTER TABLE time_entries ADD CONSTRAINT time_entries_minutes_check CHECK (minutes BETWEEN 1 AND 1440)');
            DB::statement('ALTER TABLE project_risks ADD CONSTRAINT project_risks_scale_check CHECK (impact BETWEEN 1 AND 5 AND likelihood BETWEEN 1 AND 5)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('deliverable_versions');
        Schema::dropIfExists('deliverables');
        Schema::dropIfExists('change_requests');
        Schema::dropIfExists('project_risks');
        Schema::dropIfExists('time_entries');
        Schema::dropIfExists('task_dependencies');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('board_columns');
        Schema::dropIfExists('sprints');
        Schema::dropIfExists('control_reviews');
        Schema::dropIfExists('control_domains');
        Schema::dropIfExists('project_phases');
        Schema::dropIfExists('project_forecasts');
        Schema::dropIfExists('project_baselines');
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('projects');
    }
};

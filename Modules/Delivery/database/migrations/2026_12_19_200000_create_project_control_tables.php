<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Project controls (delivery?view=control): the charter behind a baseline,
 * milestones, the delivery log, the process-group control matrix, sprint
 * retrospectives and the handover record. Risks and change requests gain the
 * fields the control desk records.
 */
return new class extends Migration
{
    public function up(): void
    {
        $projectScoped = function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
        };
        $projectFk = function (Blueprint $table): void {
            $table->index(['organization_id', 'project_id']);
            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        };
        $memberFk = function (Blueprint $table, string $column): void {
            $table->foreign(['organization_id', $column])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        };

        Schema::create('project_charters', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->foreignId('baseline_id')->nullable();
            $table->date('starts');
            $table->string('sponsor', 150);
            $table->text('outcome');
            $table->text('acceptance');
            $table->decimal('hourly_rate', 20, 4);
            $table->decimal('hours_per_point', 8, 2);
            $table->decimal('daily_hours', 8, 2);
            $table->smallInteger('review_percent');
            $table->timestampTz('approved_at');
            $table->foreignId('approved_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'project_id']);
            $projectFk($table);
            $memberFk($table, 'approved_by');
            $table->foreign(['organization_id', 'baseline_id'])
                ->references(['organization_id', 'id'])
                ->on('project_baselines')
                ->restrictOnDelete();
        });

        Schema::create('project_milestones', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->string('name', 150);
            $table->date('due_on');
            $table->foreignId('owner_id');
            $table->timestampTz('done_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $projectFk($table);
            $memberFk($table, 'owner_id');
        });

        Schema::create('project_delivery_logs', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->foreignId('member_id');
            $table->date('logged_on');
            $table->string('title', 250);
            $table->decimal('cost', 20, 4);
            $table->integer('checks_run');
            $table->integer('checks_passed');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $projectFk($table);
            $memberFk($table, 'member_id');
        });

        Schema::create('project_control_cells', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->string('cell_key', 8);
            $table->foreignId('owner_id');
            $table->string('state', 24);
            $table->text('evidence');
            $table->foreignId('updated_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'project_id', 'cell_key']);
            $projectFk($table);
            $memberFk($table, 'owner_id');
            $memberFk($table, 'updated_by');
        });

        Schema::create('sprint_retrospectives', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->string('sprint_name', 80);
            $table->text('goal');
            $table->timestampTz('closed_at');
            $table->integer('committed_points');
            $table->integer('completed_points');
            $table->text('learned');
            $table->text('improvement');
            $table->foreignId('recorded_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $projectFk($table);
            $memberFk($table, 'recorded_by');
        });

        Schema::create('project_closures', function (Blueprint $table) use ($projectScoped, $projectFk, $memberFk): void {
            $projectScoped($table);
            $table->date('closed_on');
            $table->foreignId('closed_by');
            $table->string('recipient', 200);
            $table->text('handover');
            $table->text('lessons');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'project_id']);
            $projectFk($table);
            $memberFk($table, 'closed_by');
        });

        Schema::table('project_risks', function (Blueprint $table): void {
            $table->boolean('is_issue')->default(false);
            $table->date('review_on')->nullable();
        });

        Schema::table('change_requests', function (Blueprint $table): void {
            $table->string('decision', 24)->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('change_requests', function (Blueprint $table): void {
            $table->dropColumn(['decision', 'decided_by', 'decided_at']);
        });
        Schema::table('project_risks', function (Blueprint $table): void {
            $table->dropColumn(['is_issue', 'review_on']);
        });
        Schema::dropIfExists('project_closures');
        Schema::dropIfExists('sprint_retrospectives');
        Schema::dropIfExists('project_control_cells');
        Schema::dropIfExists('project_delivery_logs');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('project_charters');
    }
};

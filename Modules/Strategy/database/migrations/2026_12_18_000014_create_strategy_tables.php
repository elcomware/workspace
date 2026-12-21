<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategic_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 180);
            $table->date('starts');
            $table->date('ends');
            $table->text('purpose');
            $table->string('status', 24);
            $table->foreignId('owner_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('annual_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id');
            $table->smallInteger('year');
            $table->foreignId('unit_id');
            $table->foreignId('owner_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'plan_id', 'year', 'unit_id'], 'annual_plans_unique');
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->restrictOnDelete();
            $table->foreign(['organization_id', 'unit_id'])->references(['organization_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('objectives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('annual_plan_id');
            $table->foreignId('parent_id')->nullable();
            $table->string('pillar', 24);
            $table->string('title', 200);
            $table->foreignId('owner_id');
            $table->decimal('weight', 7, 4);
            $table->date('due_on');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'annual_plan_id']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'annual_plan_id'])->references(['organization_id', 'id'])->on('annual_plans')->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_id'])->references(['organization_id', 'id'])->on('objectives')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('indicators', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('objective_id');
            $table->string('name', 180);
            $table->string('unit', 48);
            $table->decimal('baseline', 20, 6);
            $table->decimal('target', 20, 6);
            $table->string('direction', 16);
            $table->string('cadence', 24);
            $table->string('formula', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'objective_id']);
            $table->foreign(['organization_id', 'objective_id'])->references(['organization_id', 'id'])->on('objectives')->restrictOnDelete();
        });

        Schema::create('measurements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('indicator_id');
            $table->date('period_end');
            $table->decimal('actual', 20, 6);
            $table->foreignId('recorded_by');
            $table->timestampTz('recorded_at');
            $table->foreignId('evidence_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'indicator_id', 'period_end'], 'measurements_unique');
            $table->index(['organization_id', 'recorded_by']);
            $table->index(['organization_id', 'evidence_id']);
            $table->index(['organization_id', 'period_end'], 'metric_history');
            $table->foreign(['organization_id', 'indicator_id'])->references(['organization_id', 'id'])->on('indicators')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_id'])->references(['organization_id', 'id'])->on('assets')->restrictOnDelete();
        });

        Schema::create('stakeholders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('kind', 48);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name']);
        });

        Schema::create('stakeholder_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('stakeholder_id');
            $table->foreignId('indicator_id');
            $table->text('interest');
            $table->decimal('weight', 7, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'stakeholder_id', 'indicator_id'], 'stakeholder_interests_unique');
            $table->index(['organization_id', 'indicator_id']);
            $table->foreign(['organization_id', 'stakeholder_id'])->references(['organization_id', 'id'])->on('stakeholders')->restrictOnDelete();
            $table->foreign(['organization_id', 'indicator_id'])->references(['organization_id', 'id'])->on('indicators')->restrictOnDelete();
        });

        Schema::create('initiatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('objective_id');
            $table->foreignId('project_id')->nullable();
            $table->string('title', 180);
            $table->foreignId('owner_id');
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'objective_id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'objective_id'])->references(['organization_id', 'id'])->on('objectives')->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])->references(['organization_id', 'id'])->on('projects')->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::create('offer_strategies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id');
            $table->foreignId('offer_id');
            $table->string('positioning', 48);
            $table->text('rationale');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'plan_id', 'offer_id']);
            $table->index(['organization_id', 'offer_id']);
            $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->restrictOnDelete();
            $table->foreign(['organization_id', 'offer_id'])->references(['organization_id', 'id'])->on('offers')->restrictOnDelete();
        });

        Schema::create('offer_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('strategy_id');
            $table->date('period_end');
            $table->decimal('sales', 20, 4);
            $table->decimal('cost', 20, 4);
            $table->char('currency', 3);
            $table->decimal('quality', 7, 4);
            $table->decimal('satisfaction', 7, 4);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'strategy_id', 'period_end', 'currency'], 'offer_results_unique');
            $table->foreign(['organization_id', 'strategy_id'])->references(['organization_id', 'id'])->on('offer_strategies')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE strategic_plans ADD CONSTRAINT strategic_plans_dates_check CHECK (ends >= starts)');
            DB::statement('ALTER TABLE objectives ADD CONSTRAINT objectives_not_self_check CHECK (parent_id IS NULL OR parent_id <> id)');
            DB::statement('ALTER TABLE objectives ADD CONSTRAINT objectives_weight_check CHECK (weight BETWEEN 0 AND 100)');
            DB::statement("ALTER TABLE objectives ADD CONSTRAINT objectives_pillar_check CHECK (pillar IN ('people','process','purpose'))");
            DB::statement("ALTER TABLE indicators ADD CONSTRAINT indicators_direction_check CHECK (direction IN ('increase','decrease','maintain'))");
            DB::statement('ALTER TABLE stakeholder_interests ADD CONSTRAINT stakeholder_interests_weight_check CHECK (weight BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE offer_results ADD CONSTRAINT offer_results_quality_check CHECK (quality BETWEEN 0 AND 100)');
            DB::statement('ALTER TABLE offer_results ADD CONSTRAINT offer_results_satisfaction_check CHECK (satisfaction BETWEEN 0 AND 100)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_results');
        Schema::dropIfExists('offer_strategies');
        Schema::dropIfExists('initiatives');
        Schema::dropIfExists('stakeholder_interests');
        Schema::dropIfExists('stakeholders');
        Schema::dropIfExists('measurements');
        Schema::dropIfExists('indicators');
        Schema::dropIfExists('objectives');
        Schema::dropIfExists('annual_plans');
        Schema::dropIfExists('strategic_plans');
    }
};

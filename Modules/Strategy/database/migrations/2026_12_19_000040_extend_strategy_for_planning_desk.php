<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The planning desk works with multi-year objectives: one objective per annual
 * plan, threaded across the plan's years by goal_key, each with one indicator
 * carrying that year's target. Stakeholder commitments follow the same thread
 * (stake_key) and either reuse the objective's measurements or keep their own
 * readings.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite rebuilds a table when foreign keys are added; views reading it
        // (media_usage) must be dropped first and recreated afterwards.
        $views = DB::getDriverName() === 'sqlite'
            ? DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'view'")
            : [];
        foreach ($views as $view) {
            DB::statement('DROP VIEW IF EXISTS "'.$view->name.'"');
        }

        $this->apply();

        foreach ($views as $view) {
            DB::statement($view->sql);
        }
    }

    private function apply(): void
    {
        Schema::table('strategic_plans', function (Blueprint $table): void {
            $table->string('approach', 48)->default('Differentiation');
        });

        Schema::table('objectives', function (Blueprint $table): void {
            $table->uuid('goal_key')->nullable();
            $table->string('audience', 120)->nullable();
            $table->string('milestone', 300)->nullable();
            $table->index(['organization_id', 'goal_key']);
        });

        Schema::table('indicators', function (Blueprint $table): void {
            $table->string('method', 16)->default('Latest');
        });

        Schema::table('measurements', function (Blueprint $table): void {
            $table->text('note')->nullable();
        });

        Schema::table('stakeholder_interests', function (Blueprint $table): void {
            $table->dropUnique('stakeholder_interests_unique');
            $table->uuid('stake_key')->nullable();
            $table->string('source', 16)->default('Objective');
            $table->string('measure', 140)->nullable();
            $table->string('symbol', 24)->nullable();
            $table->string('method', 16)->default('Latest');
            $table->boolean('lower_is_better')->default(false);
            $table->decimal('target', 20, 6)->nullable();
            $table->unique(['organization_id', 'stake_key', 'indicator_id'], 'stakeholder_interests_stake_unique');
        });

        Schema::create('stakeholder_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('interest_id');
            $table->date('observed_on');
            $table->decimal('value', 20, 6);
            $table->text('note');
            $table->foreignId('recorded_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'interest_id']);
            $table->foreign(['organization_id', 'interest_id'])->references(['organization_id', 'id'])->on('stakeholder_interests')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        Schema::table('offer_results', function (Blueprint $table): void {
            $table->dropUnique('offer_results_unique');
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->index(['organization_id', 'strategy_id', 'period_end']);
        });
    }

    public function down(): void
    {
        Schema::table('offer_results', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'strategy_id', 'period_end']);
            $table->dropColumn(['note', 'recorded_by']);
            $table->unique(['organization_id', 'strategy_id', 'period_end', 'currency'], 'offer_results_unique');
        });
        Schema::dropIfExists('stakeholder_readings');
        Schema::table('stakeholder_interests', function (Blueprint $table): void {
            $table->dropUnique('stakeholder_interests_stake_unique');
            $table->dropColumn(['stake_key', 'source', 'measure', 'symbol', 'method', 'lower_is_better', 'target']);
            $table->unique(['organization_id', 'stakeholder_id', 'indicator_id'], 'stakeholder_interests_unique');
        });
        Schema::table('measurements', function (Blueprint $table): void {
            $table->dropColumn('note');
        });
        Schema::table('indicators', function (Blueprint $table): void {
            $table->dropColumn('method');
        });
        Schema::table('objectives', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'goal_key']);
            $table->dropColumn(['goal_key', 'audience', 'milestone']);
        });
        Schema::table('strategic_plans', function (Blueprint $table): void {
            $table->dropColumn('approach');
        });
    }
};

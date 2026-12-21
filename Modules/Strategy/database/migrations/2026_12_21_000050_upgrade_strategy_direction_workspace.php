<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Additive upgrade for the Direction workspace:
 * - Mission, vision, values on strategic_plans
 * - Configurable Balanced Scorecard perspectives (strategy_perspectives)
 * - Objective links (cause->effect strategy map arrows), period, level, team, confidence, status
 * - Multi-KR OKRs (key_results) and check-in history with optional media evidence (key_result_checkins)
 * - KPI library metadata (definition, owner, green/amber/red thresholds, KPI tree parent, quarterly targets)
 * - Initiative portfolio fields (budget, spent, dates, baseline, progress, value/effort scores, health)
 * - Stakeholder power/interest coordinates and engagement strategy
 * - Quarterly strategy reviews (strategy_reviews)
 *
 * PostgreSQL's objectives_pillar_check constraint is kept intact; pillar always stores
 * one of 'people', 'process', or 'purpose' alongside perspective_id.
 */
return new class extends Migration
{
    public function up(): void
    {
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
            if (! Schema::hasColumn('strategic_plans', 'mission')) {
                $table->text('mission')->nullable();
            }
            if (! Schema::hasColumn('strategic_plans', 'vision')) {
                $table->text('vision')->nullable();
            }
            if (! Schema::hasColumn('strategic_plans', 'values')) {
                $table->json('values')->nullable();
            }
        });

        if (! Schema::hasTable('strategy_perspectives')) {
            Schema::create('strategy_perspectives', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('plan_id');
                $table->string('code', 32);
                $table->string('name', 100);
                $table->string('description', 240)->nullable();
                $table->unsignedSmallInteger('position')->default(0);
                $table->string('color_token', 32)->default('--chart-1');
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->unique(['organization_id', 'plan_id', 'code'], 'strategy_perspectives_unique');
                $table->index(['organization_id', 'plan_id', 'position'], 'strategy_perspectives_order_idx');
                $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->cascadeOnDelete();
            });
        }

        Schema::table('objectives', function (Blueprint $table): void {
            if (! Schema::hasColumn('objectives', 'perspective_id')) {
                $table->unsignedBigInteger('perspective_id')->nullable();
                $table->index(['organization_id', 'perspective_id'], 'objectives_perspective_idx');
            }
            if (! Schema::hasColumn('objectives', 'period')) {
                $table->string('period', 24)->default('FY2026');
            }
            if (! Schema::hasColumn('objectives', 'level')) {
                $table->string('level', 16)->default('company');
            }
            if (! Schema::hasColumn('objectives', 'team_name')) {
                $table->string('team_name', 120)->nullable();
            }
            if (! Schema::hasColumn('objectives', 'confidence')) {
                $table->unsignedTinyInteger('confidence')->default(70);
            }
            if (! Schema::hasColumn('objectives', 'status')) {
                $table->string('status', 24)->default('on_track');
            }
            if (! Schema::hasColumn('objectives', 'description')) {
                $table->text('description')->nullable();
            }
        });

        if (! Schema::hasTable('objective_links')) {
            Schema::create('objective_links', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('plan_id');
                $table->unsignedBigInteger('from_objective_id');
                $table->unsignedBigInteger('to_objective_id');
                $table->string('label', 120)->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->unique(['organization_id', 'from_objective_id', 'to_objective_id'], 'objective_links_unique');
                $table->index(['organization_id', 'plan_id'], 'objective_links_plan_idx');
                $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('key_results')) {
            Schema::create('key_results', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('objective_id');
                $table->unsignedBigInteger('owner_id')->nullable();
                $table->string('title', 220);
                $table->string('metric_type', 24)->default('percent');
                $table->string('unit', 32)->default('%');
                $table->decimal('baseline', 20, 6)->default(0);
                $table->decimal('target', 20, 6);
                $table->decimal('current_value', 20, 6)->default(0);
                $table->string('direction', 16)->default('increase');
                $table->string('method', 24)->default('latest');
                $table->unsignedTinyInteger('confidence')->default(70);
                $table->decimal('weight', 7, 4)->default(1);
                $table->date('due_on')->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->index(['organization_id', 'objective_id'], 'key_results_objective_idx');
                $table->foreign(['organization_id', 'objective_id'])->references(['organization_id', 'id'])->on('objectives')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('key_result_checkins')) {
            Schema::create('key_result_checkins', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('key_result_id')->constrained('key_results')->cascadeOnDelete();
                $table->unsignedBigInteger('recorded_by');
                $table->date('observed_on');
                $table->decimal('value', 20, 6);
                $table->unsignedTinyInteger('confidence')->default(70);
                $table->text('comment')->nullable();
                $table->unsignedBigInteger('evidence_asset_id')->nullable();
                $table->string('evidence_title', 200)->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->index(['organization_id', 'key_result_id', 'observed_on'], 'kr_checkins_kr_date_idx');
            });
        }

        Schema::table('indicators', function (Blueprint $table): void {
            if (! Schema::hasColumn('indicators', 'definition')) {
                $table->text('definition')->nullable();
            }
            if (! Schema::hasColumn('indicators', 'owner_id')) {
                $table->unsignedBigInteger('owner_id')->nullable();
            }
            if (! Schema::hasColumn('indicators', 'threshold_green')) {
                $table->decimal('threshold_green', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('indicators', 'threshold_amber')) {
                $table->decimal('threshold_amber', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('indicators', 'threshold_red')) {
                $table->decimal('threshold_red', 20, 6)->nullable();
            }
            if (! Schema::hasColumn('indicators', 'parent_indicator_id')) {
                $table->unsignedBigInteger('parent_indicator_id')->nullable();
            }
            if (! Schema::hasColumn('indicators', 'quarterly_targets')) {
                $table->json('quarterly_targets')->nullable();
            }
        });

        Schema::table('initiatives', function (Blueprint $table): void {
            if (! Schema::hasColumn('initiatives', 'plan_id')) {
                $table->unsignedBigInteger('plan_id')->nullable();
                $table->index(['organization_id', 'plan_id'], 'initiatives_plan_idx');
            }
            if (! Schema::hasColumn('initiatives', 'description')) {
                $table->text('description')->nullable();
            }
            if (! Schema::hasColumn('initiatives', 'budget')) {
                $table->decimal('budget', 16, 2)->default(0);
            }
            if (! Schema::hasColumn('initiatives', 'spent')) {
                $table->decimal('spent', 16, 2)->default(0);
            }
            if (! Schema::hasColumn('initiatives', 'starts_on')) {
                $table->date('starts_on')->nullable();
            }
            if (! Schema::hasColumn('initiatives', 'ends_on')) {
                $table->date('ends_on')->nullable();
            }
            if (! Schema::hasColumn('initiatives', 'baseline_start')) {
                $table->date('baseline_start')->nullable();
            }
            if (! Schema::hasColumn('initiatives', 'baseline_end')) {
                $table->date('baseline_end')->nullable();
            }
            if (! Schema::hasColumn('initiatives', 'progress')) {
                $table->unsignedTinyInteger('progress')->default(0);
            }
            if (! Schema::hasColumn('initiatives', 'value_score')) {
                $table->unsignedTinyInteger('value_score')->default(3);
            }
            if (! Schema::hasColumn('initiatives', 'effort_score')) {
                $table->unsignedTinyInteger('effort_score')->default(3);
            }
            if (! Schema::hasColumn('initiatives', 'health')) {
                $table->string('health', 24)->default('on_track');
            }
        });

        Schema::table('stakeholders', function (Blueprint $table): void {
            if (! Schema::hasColumn('stakeholders', 'power')) {
                $table->unsignedTinyInteger('power')->default(3);
            }
            if (! Schema::hasColumn('stakeholders', 'interest_level')) {
                $table->unsignedTinyInteger('interest_level')->default(3);
            }
            if (! Schema::hasColumn('stakeholders', 'engagement_strategy')) {
                $table->string('engagement_strategy', 64)->nullable();
            }
            if (! Schema::hasColumn('stakeholders', 'owner_id')) {
                $table->unsignedBigInteger('owner_id')->nullable();
            }
            if (! Schema::hasColumn('stakeholders', 'notes')) {
                $table->text('notes')->nullable();
            }
        });

        if (! Schema::hasTable('strategy_reviews')) {
            Schema::create('strategy_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('organization_id')->constrained()->restrictOnDelete();
                $table->foreignId('plan_id');
                $table->string('title', 180);
                $table->string('quarter', 16);
                $table->date('scheduled_on');
                $table->string('status', 24)->default('scheduled');
                $table->unsignedBigInteger('chair_id')->nullable();
                $table->json('agenda')->nullable();
                $table->json('decisions')->nullable();
                $table->json('actions')->nullable();
                $table->unsignedBigInteger('exported_document_id')->nullable();
                $table->text('summary')->nullable();
                $table->timestampTz('created_at')->useCurrent();
                $table->timestampTz('updated_at')->useCurrent();

                $table->index(['organization_id', 'plan_id', 'scheduled_on'], 'strategy_reviews_plan_date_idx');
                $table->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_reviews');
        Schema::table('stakeholders', function (Blueprint $table): void {
            foreach (['power', 'interest_level', 'engagement_strategy', 'owner_id', 'notes'] as $col) {
                if (Schema::hasColumn('stakeholders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::table('initiatives', function (Blueprint $table): void {
            foreach (['plan_id', 'description', 'budget', 'spent', 'starts_on', 'ends_on', 'baseline_start', 'baseline_end', 'progress', 'value_score', 'effort_score', 'health'] as $col) {
                if (Schema::hasColumn('initiatives', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::table('indicators', function (Blueprint $table): void {
            foreach (['definition', 'owner_id', 'threshold_green', 'threshold_amber', 'threshold_red', 'parent_indicator_id', 'quarterly_targets'] as $col) {
                if (Schema::hasColumn('indicators', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::dropIfExists('key_result_checkins');
        Schema::dropIfExists('key_results');
        Schema::dropIfExists('objective_links');
        Schema::table('objectives', function (Blueprint $table): void {
            foreach (['perspective_id', 'period', 'level', 'team_name', 'confidence', 'status', 'description'] as $col) {
                if (Schema::hasColumn('objectives', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::dropIfExists('strategy_perspectives');
        Schema::table('strategic_plans', function (Blueprint $table): void {
            foreach (['mission', 'vision', 'values'] as $col) {
                if (Schema::hasColumn('strategic_plans', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

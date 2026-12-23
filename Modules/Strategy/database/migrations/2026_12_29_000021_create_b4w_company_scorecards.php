<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_plans', fn (Blueprint $t) => $t->unique(['organization_id', 'plan_id', 'year', 'id'], 'b4w_company_annual_scope_unique'));
        Schema::table('objectives', fn (Blueprint $t) => $t->unique(['organization_id', 'annual_plan_id', 'id'], 'b4w_company_objective_scope_unique'));
        Schema::table('indicators', fn (Blueprint $t) => $t->unique(['organization_id', 'objective_id', 'id'], 'b4w_company_indicator_scope_unique'));
        Schema::create('b4w_company_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('organization_id')->constrained()->restrictOnDelete();
            $t->foreignId('plan_id');
            $t->smallInteger('year');
            $t->unsignedInteger('revision');
            $t->foreignId('previous_id')->nullable();
            $t->foreignId('recorded_by');
            $t->jsonb('configuration');
            // All anchor IDs as known at record time, distinct from selected.
            $t->jsonb('available_anchors');
            $t->timestampTz('recorded_at')->useCurrent();
            $t->unique(['organization_id', 'id']);
            $t->unique(['organization_id', 'plan_id', 'year', 'id'], 'b4w_cv_scope_unique');
            $t->unique(['organization_id', 'plan_id', 'year', 'revision'], 'b4w_cv_rev_unique');
            $t->index(['organization_id', 'plan_id', 'year', 'previous_id'], 'b4w_cv_prev_idx');
            $t->index(['organization_id', 'recorded_by'], 'b4w_cv_actor_idx');
            $t->foreign(['organization_id', 'plan_id'])->references(['organization_id', 'id'])->on('strategic_plans')->restrictOnDelete();
            $t->foreign(['organization_id', 'plan_id', 'year', 'previous_id'], 'b4w_cv_prev_fk')->references(['organization_id', 'plan_id', 'year', 'id'])->on('b4w_company_versions')->restrictOnDelete();
            $t->foreign(['organization_id', 'recorded_by'], 'b4w_cv_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('b4w_company_anchors', function (Blueprint $t): void {
            $t->foreignId('organization_id');
            $t->foreignId('plan_id');
            $t->smallInteger('year');
            $t->foreignId('version_id');
            $t->foreignId('annual_plan_id');
            $t->primary(['organization_id', 'version_id', 'annual_plan_id'], 'b4w_ca_pk');
            $t->index(['organization_id', 'plan_id', 'year', 'version_id'], 'b4w_ca_version_idx');
            $t->index(['organization_id', 'plan_id', 'year', 'annual_plan_id'], 'b4w_ca_anchor_idx');
            $t->foreign(['organization_id', 'plan_id', 'year', 'version_id'], 'b4w_ca_version_fk')->references(['organization_id', 'plan_id', 'year', 'id'])->on('b4w_company_versions')->restrictOnDelete();
            $t->foreign(['organization_id', 'plan_id', 'year', 'annual_plan_id'], 'b4w_ca_anchor_fk')->references(['organization_id', 'plan_id', 'year', 'id'])->on('annual_plans')->restrictOnDelete();
        });
        Schema::create('b4w_company_metrics', function (Blueprint $t): void {
            $t->foreignId('organization_id');
            $t->foreignId('version_id');
            $t->foreignId('annual_plan_id');
            $t->foreignId('indicator_id');
            $t->foreignId('objective_id');
            $t->primary(['organization_id', 'version_id', 'indicator_id'], 'b4w_cm_pk');
            $t->index(['organization_id', 'version_id', 'annual_plan_id'], 'b4w_cm_anchor_idx');
            $t->index(['organization_id', 'indicator_id'], 'b4w_cm_indicator_idx');
            $t->index(['organization_id', 'objective_id', 'indicator_id'], 'b4w_cm_indicator_scope_idx');
            $t->index(['organization_id', 'annual_plan_id', 'objective_id'], 'b4w_cm_objective_scope_idx');
            $t->foreign(['organization_id', 'version_id', 'annual_plan_id'], 'b4w_cm_anchor_fk')->references(['organization_id', 'version_id', 'annual_plan_id'])->on('b4w_company_anchors')->restrictOnDelete();
            $t->foreign(['organization_id', 'objective_id', 'indicator_id'], 'b4w_cm_indicator_fk')->references(['organization_id', 'objective_id', 'id'])->on('indicators')->restrictOnDelete();
            $t->foreign(['organization_id', 'annual_plan_id', 'objective_id'], 'b4w_cm_objective_fk')->references(['organization_id', 'annual_plan_id', 'id'])->on('objectives')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('b4w_company_metrics');
        Schema::dropIfExists('b4w_company_anchors');
        // SQLite DROP with a self-referencing RESTRICT FK otherwise attempts
        // to delete referenced rows before dropping the whole table.
        Schema::withoutForeignKeyConstraints(fn () => Schema::dropIfExists('b4w_company_versions'));
        Schema::table('indicators', fn (Blueprint $t) => $t->dropUnique('b4w_company_indicator_scope_unique'));
        Schema::table('objectives', fn (Blueprint $t) => $t->dropUnique('b4w_company_objective_scope_unique'));
        Schema::table('annual_plans', fn (Blueprint $t) => $t->dropUnique('b4w_company_annual_scope_unique'));
    }
};

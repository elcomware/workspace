<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_plans', function (Blueprint $table): void {
            $table->unique(['organization_id', 'plan_id', 'id'], 'b4w_annual_plan_scope_unique');
        });
        Schema::create('b4w_plan_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id');
            $table->foreignId('annual_plan_id');
            $table->foreignId('previous_id')->nullable();
            $table->foreignId('recorded_by');
            $table->unsignedInteger('revision');
            $table->date('period_start');
            $table->date('period_end');
            $table->jsonb('configuration');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'b4w_version_org_unique');
            $table->unique(['organization_id', 'annual_plan_id', 'id'], 'b4w_version_anchor_unique');
            $table->unique(['organization_id', 'annual_plan_id', 'revision'], 'b4w_version_revision_unique');
            $table->index(['organization_id', 'plan_id', 'annual_plan_id'], 'b4w_version_annual_idx');
            $table->index(['organization_id', 'annual_plan_id', 'previous_id'], 'b4w_version_previous_idx');
            $table->index(['organization_id', 'recorded_by'], 'b4w_version_actor_idx');
            $table->foreign(['organization_id', 'plan_id', 'annual_plan_id'], 'b4w_version_annual_fk')->references(['organization_id', 'plan_id', 'id'])->on('annual_plans')->restrictOnDelete();
            $table->foreign(['organization_id', 'annual_plan_id', 'previous_id'], 'b4w_version_previous_fk')->references(['organization_id', 'annual_plan_id', 'id'])->on('b4w_plan_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'recorded_by'], 'b4w_version_actor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
        Schema::create('b4w_version_indicators', function (Blueprint $table): void {
            $table->foreignId('organization_id');
            $table->foreignId('version_id');
            $table->foreignId('indicator_id');
            $table->primary(['organization_id', 'version_id', 'indicator_id'], 'b4w_indicator_unique');
            $table->index(['organization_id', 'indicator_id'], 'b4w_indicator_ref_idx');
            $table->foreign(['organization_id', 'version_id'], 'b4w_indicator_version_fk')->references(['organization_id', 'id'])->on('b4w_plan_versions')->restrictOnDelete();
            $table->foreign(['organization_id', 'indicator_id'], 'b4w_indicator_ref_fk')->references(['organization_id', 'id'])->on('indicators')->restrictOnDelete();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE b4w_plan_versions ADD CONSTRAINT b4w_version_dates_check CHECK (period_start <= period_end AND revision > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('b4w_version_indicators');
        Schema::dropIfExists('b4w_plan_versions');
        Schema::table('annual_plans', fn (Blueprint $table) => $table->dropUnique('b4w_annual_plan_scope_unique'));
    }
};

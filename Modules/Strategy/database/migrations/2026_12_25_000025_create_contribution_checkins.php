<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contribution_definitions', function (Blueprint $table): void {
            $table->string('measurement_kind', 12)->default('scalar');
        });
        Schema::create('contribution_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_id');
            $table->foreignId('definition_id');
            $table->foreignId('previous_id')->nullable();
            $table->unsignedInteger('revision');
            $table->date('period_start');
            $table->date('period_end');
            $table->date('observed_on');
            $table->string('kind', 12);
            $table->decimal('value', 20, 6)->nullable();
            $table->decimal('numerator', 20, 6)->nullable();
            $table->decimal('denominator', 20, 6)->nullable();
            $table->text('note');
            $table->string('status', 16);
            $table->foreignId('submitted_by');
            $table->timestampTz('submitted_at');
            $table->foreignId('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestampsTz();
            $table->unique(['organization_id', 'id'], 'contribution_checkin_org_id_unique');
            $table->unique(['organization_id', 'contribution_id', 'definition_id', 'period_start', 'period_end', 'id'], 'contribution_checkin_identity_unique');
            $table->unique(['organization_id', 'contribution_id', 'period_start', 'period_end', 'revision'], 'contribution_checkin_period_revision_unique');
            $table->index(['organization_id', 'contribution_id', 'definition_id'], 'contribution_checkin_definition_idx');
            $table->index(['organization_id', 'contribution_id', 'definition_id', 'period_start', 'period_end', 'previous_id'], 'contribution_checkin_previous_idx');
            $table->foreign(['organization_id', 'contribution_id'], 'contribution_checkin_contribution_fk')->references(['organization_id', 'id'])->on('strategic_contributions')->restrictOnDelete();
            $table->foreign(['organization_id', 'contribution_id', 'definition_id'], 'contribution_checkin_definition_fk')->references(['organization_id', 'contribution_id', 'id'])->on('contribution_definitions')->restrictOnDelete();
            $table->foreign(['organization_id', 'contribution_id', 'definition_id', 'period_start', 'period_end', 'previous_id'], 'contribution_checkin_previous_fk')->references(['organization_id', 'contribution_id', 'definition_id', 'period_start', 'period_end', 'id'])->on('contribution_checkins')->restrictOnDelete();
            foreach (['submitted_by', 'decided_by'] as $actor) {
                $table->index(['organization_id', $actor], 'contribution_checkin_'.$actor.'_idx');
                $table->foreign(['organization_id', $actor], 'contribution_checkin_'.$actor.'_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE contribution_definitions ADD CONSTRAINT contribution_definition_measurement_kind CHECK (measurement_kind = 'scalar' OR (measurement_kind = 'ratio' AND unit = '%' AND baseline BETWEEN 0 AND 100 AND target BETWEEN 0 AND 100))");
            DB::statement('ALTER TABLE contribution_checkins ADD CONSTRAINT contribution_checkin_period_check CHECK (period_start <= observed_on AND observed_on <= period_end AND revision > 0 AND ((revision = 1 AND previous_id IS NULL) OR (revision > 1 AND previous_id IS NOT NULL)))');
            DB::statement("ALTER TABLE contribution_checkins ADD CONSTRAINT contribution_checkin_value_check CHECK ((kind = 'scalar' AND value IS NOT NULL AND numerator IS NULL AND denominator IS NULL) OR (kind = 'ratio' AND value IS NULL AND numerator IS NOT NULL AND denominator IS NOT NULL AND denominator > 0 AND numerator >= 0 AND numerator <= denominator))");
            DB::statement("ALTER TABLE contribution_checkins ADD CONSTRAINT contribution_checkin_status_check CHECK ((status = 'submitted' AND decided_by IS NULL AND decided_at IS NULL AND decision_reason IS NULL) OR (status IN ('returned','validated') AND decided_by IS NOT NULL AND decided_by <> submitted_by AND decided_at IS NOT NULL AND (status <> 'returned' OR (decision_reason IS NOT NULL AND length(trim(decision_reason)) > 0))))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_checkins');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE contribution_definitions DROP CONSTRAINT contribution_definition_measurement_kind');
        }
        Schema::table('contribution_definitions', fn (Blueprint $table) => $table->dropColumn('measurement_kind'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategic_contributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('objective_id');
            $table->foreignId('indicator_id')->nullable();
            $table->foreignId('parent_id')->nullable();
            $table->string('scope', 24);
            $table->foreignId('unit_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->foreignId('employee_id')->nullable();
            $table->string('relationship', 24);
            $table->foreignId('assigned_by');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'strategy_contribution_org_id_unique');
            $table->index(['organization_id', 'objective_id'], 'strategy_contribution_objective_idx');
            foreach (['objective_id' => 'objectives', 'indicator_id' => 'indicators', 'parent_id' => 'strategic_contributions', 'unit_id' => 'units', 'team_id' => 'teams', 'employee_id' => 'employees', 'assigned_by' => 'memberships'] as $column => $target) {
                if ($column !== 'objective_id') {
                    $table->index(['organization_id', $column], 'contribution_'.$column.'_idx');
                }
                $table->foreign(['organization_id', $column], 'contribution_'.$column.'_fk')->references(['organization_id', 'id'])->on($target)->restrictOnDelete();
            }
        });
        Schema::create('contribution_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('contribution_id');
            $table->unsignedInteger('revision');
            $table->foreignId('previous_id')->nullable();
            $table->foreignId('parent_definition_id')->nullable();
            $table->string('title', 200);
            $table->string('pillar', 24);
            $table->decimal('baseline', 20, 6);
            $table->decimal('target', 20, 6);
            $table->string('unit', 48);
            $table->string('direction', 16);
            $table->date('starts');
            $table->date('ends');
            $table->text('method');
            $table->jsonb('source_definition')->nullable();
            $table->string('status', 24);
            $table->foreignId('created_by');
            $table->foreignId('submitted_by')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
            $table->unique(['organization_id', 'id'], 'contribution_definition_org_id_unique');
            $table->unique(['organization_id', 'contribution_id', 'id'], 'contribution_definition_identity_unique');
            $table->unique(['organization_id', 'contribution_id', 'revision'], 'contribution_definition_revision_unique');
            $table->index(['organization_id', 'contribution_id', 'status'], 'contribution_definition_status_idx');
            $table->foreign(['organization_id', 'contribution_id'], 'contribution_definition_contribution_fk')->references(['organization_id', 'id'])->on('strategic_contributions')->restrictOnDelete();
            $table->foreign(['organization_id', 'contribution_id', 'previous_id'], 'contribution_definition_previous_fk')->references(['organization_id', 'contribution_id', 'id'])->on('contribution_definitions')->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_definition_id'], 'contribution_definition_parent_fk')->references(['organization_id', 'id'])->on('contribution_definitions')->restrictOnDelete();
            $table->index(['organization_id', 'parent_definition_id'], 'contribution_definition_parent_idx');
            $table->index(['organization_id', 'contribution_id', 'previous_id'], 'contribution_definition_previous_idx');
            foreach (['created_by', 'submitted_by', 'decided_by'] as $column) {
                $table->index(['organization_id', $column], 'contribution_definition_'.$column.'_idx');
                $table->foreign(['organization_id', $column], 'contribution_definition_'.$column.'_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
            }
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE strategic_contributions ADD CONSTRAINT contribution_scope_check CHECK ((scope = 'organization' AND unit_id IS NULL AND team_id IS NULL AND employee_id IS NULL) OR (scope = 'unit' AND unit_id IS NOT NULL AND team_id IS NULL AND employee_id IS NULL) OR (scope = 'team' AND unit_id IS NULL AND team_id IS NOT NULL AND employee_id IS NULL) OR (scope = 'employee' AND unit_id IS NULL AND team_id IS NULL AND employee_id IS NOT NULL))");
            DB::statement("ALTER TABLE strategic_contributions ADD CONSTRAINT contribution_relationship_check CHECK (relationship IN ('supporting', 'candidate_result') AND (relationship <> 'candidate_result' OR indicator_id IS NOT NULL))");
            DB::statement("ALTER TABLE contribution_definitions ADD CONSTRAINT contribution_definition_status_check CHECK (status IN ('draft', 'submitted', 'returned', 'validated') AND revision > 0 AND starts <= ends AND (revision = 1 AND previous_id IS NULL OR revision > 1 AND previous_id IS NOT NULL) AND ((status = 'draft' AND submitted_by IS NULL AND submitted_at IS NULL AND decided_by IS NULL AND decided_at IS NULL AND decision_reason IS NULL) OR (status = 'submitted' AND submitted_by IS NOT NULL AND submitted_at IS NOT NULL AND decided_by IS NULL AND decided_at IS NULL AND decision_reason IS NULL) OR (status IN ('returned','validated') AND submitted_by IS NOT NULL AND submitted_at IS NOT NULL AND decided_by IS NOT NULL AND decided_by <> submitted_by AND decided_at IS NOT NULL AND (status <> 'returned' OR (decision_reason IS NOT NULL AND length(trim(decision_reason)) > 0)))))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_definitions');
        Schema::dropIfExists('strategic_contributions');
    }
};

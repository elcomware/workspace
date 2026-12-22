<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_records', function (Blueprint $table): void {
            $table->index(['change_id'], 'delivery_records_change_fk_idx');
        });
        Schema::table('delivery_templates', function (Blueprint $table): void {
            $table->index(['organization_id'], 'delivery_templates_org_fk_idx');
        });
        Schema::table('phase_gate_files', function (Blueprint $table): void {
            $table->index(['attached_by'], 'phase_gate_files_attached_by_fk_idx');
            $table->index(['version_id'], 'phase_gate_files_version_fk_idx');
        });
        Schema::table('phase_gates', function (Blueprint $table): void {
            $table->index(['author_id'], 'phase_gates_author_fk_idx');
            $table->index(['change_id'], 'phase_gates_change_fk_idx');
            $table->index(['client_id'], 'phase_gates_client_fk_idx');
            $table->index(['decided_by'], 'phase_gates_decided_by_fk_idx');
            $table->index(['organization_id', 'project_id', 'phase_id'], 'phase_gates_org_project_phase_fk_idx');
        });
        Schema::table('project_charters', function (Blueprint $table): void {
            $table->index(['organization_id', 'approved_by'], 'project_charters_org_approved_by_fk_idx');
            $table->index(['organization_id', 'baseline_id'], 'project_charters_org_baseline_fk_idx');
        });
        Schema::table('project_client_posts', function (Blueprint $table): void {
            $table->index(['author_id'], 'project_client_posts_author_fk_idx');
        });
        Schema::table('project_closures', function (Blueprint $table): void {
            $table->index(['organization_id', 'closed_by'], 'project_closures_org_closed_by_fk_idx');
        });
        Schema::table('project_control_cells', function (Blueprint $table): void {
            $table->index(['organization_id', 'owner_id'], 'project_control_cells_org_owner_fk_idx');
            $table->index(['organization_id', 'updated_by'], 'project_control_cells_org_updated_by_fk_idx');
        });
        Schema::table('project_delivery_logs', function (Blueprint $table): void {
            $table->index(['organization_id', 'member_id'], 'project_delivery_logs_org_member_fk_idx');
        });
        Schema::table('project_milestones', function (Blueprint $table): void {
            $table->index(['organization_id', 'owner_id'], 'project_milestones_org_owner_fk_idx');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->index(['organization_id', 'account_id', 'contract_id'], 'projects_org_account_contract_fk_idx');
        });
        Schema::table('sprint_retrospectives', function (Blueprint $table): void {
            $table->index(['organization_id', 'recorded_by'], 'sprint_retrospectives_org_recorded_by_fk_idx');
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'project_id', 'parent_id'], 'tasks_org_project_parent_fk_idx');
            $table->index(['organization_id', 'project_id', 'phase_id'], 'tasks_org_project_phase_fk_idx');
            $table->index(['organization_id', 'project_id', 'sprint_id'], 'tasks_org_project_sprint_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_records', function (Blueprint $table): void {
            $table->dropIndex('delivery_records_change_fk_idx');
        });
        Schema::table('delivery_templates', function (Blueprint $table): void {
            $table->dropIndex('delivery_templates_org_fk_idx');
        });
        Schema::table('phase_gate_files', function (Blueprint $table): void {
            $table->dropIndex('phase_gate_files_attached_by_fk_idx');
            $table->dropIndex('phase_gate_files_version_fk_idx');
        });
        Schema::table('phase_gates', function (Blueprint $table): void {
            $table->dropIndex('phase_gates_author_fk_idx');
            $table->dropIndex('phase_gates_change_fk_idx');
            $table->dropIndex('phase_gates_client_fk_idx');
            $table->dropIndex('phase_gates_decided_by_fk_idx');
            $table->dropIndex('phase_gates_org_project_phase_fk_idx');
        });
        Schema::table('project_charters', function (Blueprint $table): void {
            $table->dropIndex('project_charters_org_approved_by_fk_idx');
            $table->dropIndex('project_charters_org_baseline_fk_idx');
        });
        Schema::table('project_client_posts', function (Blueprint $table): void {
            $table->dropIndex('project_client_posts_author_fk_idx');
        });
        Schema::table('project_closures', function (Blueprint $table): void {
            $table->dropIndex('project_closures_org_closed_by_fk_idx');
        });
        Schema::table('project_control_cells', function (Blueprint $table): void {
            $table->dropIndex('project_control_cells_org_owner_fk_idx');
            $table->dropIndex('project_control_cells_org_updated_by_fk_idx');
        });
        Schema::table('project_delivery_logs', function (Blueprint $table): void {
            $table->dropIndex('project_delivery_logs_org_member_fk_idx');
        });
        Schema::table('project_milestones', function (Blueprint $table): void {
            $table->dropIndex('project_milestones_org_owner_fk_idx');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropIndex('projects_org_account_contract_fk_idx');
        });
        Schema::table('sprint_retrospectives', function (Blueprint $table): void {
            $table->dropIndex('sprint_retrospectives_org_recorded_by_fk_idx');
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex('tasks_org_project_parent_fk_idx');
            $table->dropIndex('tasks_org_project_phase_fk_idx');
            $table->dropIndex('tasks_org_project_sprint_fk_idx');
        });
    }
};

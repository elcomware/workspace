<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_records', function (Blueprint $table): void {
            $table->index(['project_id', 'kind', 'updated_at', 'id'], 'delivery_register_kind_order_idx');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->index(['organization_id', 'stage', 'id'], 'projects_org_stage_order_idx');
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'project_id', 'assignee_id', 'id'], 'tasks_project_owner_order_idx');
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'project_id', 'sprint_id', 'id'], 'tasks_project_sprint_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex('tasks_project_sprint_order_idx');
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex('tasks_project_owner_order_idx');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropIndex('projects_org_stage_order_idx');
        });
        Schema::table('delivery_records', function (Blueprint $table): void {
            $table->dropIndex('delivery_register_kind_order_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->index(['organization_id', 'vacancy_id', 'stage_id'], 'applications_org_vacancy_stage_fk_idx');
        });
        Schema::table('onboarding_tasks', function (Blueprint $table): void {
            $table->index(['organization_id', 'completed_by_id'], 'onboarding_tasks_org_completed_by_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->dropIndex('applications_org_vacancy_stage_fk_idx');
        });
        Schema::table('onboarding_tasks', function (Blueprint $table): void {
            $table->dropIndex('onboarding_tasks_org_completed_by_fk_idx');
        });
    }
};

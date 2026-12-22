<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('key_result_checkins', function (Blueprint $table): void {
            $table->index(['key_result_id'], 'key_result_checkins_key_result_fk_idx');
        });
        Schema::table('stakeholder_interests', function (Blueprint $table): void {
            $table->index(['organization_id', 'stakeholder_id'], 'stakeholder_interests_org_stakeholder_fk_idx');
        });
        Schema::table('stakeholder_readings', function (Blueprint $table): void {
            $table->index(['organization_id', 'recorded_by'], 'stakeholder_readings_org_recorded_by_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('key_result_checkins', function (Blueprint $table): void {
            $table->dropIndex('key_result_checkins_key_result_fk_idx');
        });
        Schema::table('stakeholder_interests', function (Blueprint $table): void {
            $table->dropIndex('stakeholder_interests_org_stakeholder_fk_idx');
        });
        Schema::table('stakeholder_readings', function (Blueprint $table): void {
            $table->dropIndex('stakeholder_readings_org_recorded_by_fk_idx');
        });
    }
};

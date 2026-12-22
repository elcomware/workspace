<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appraisals', function (Blueprint $table): void {
            $table->index(['organization_id', 'cycle_id', 'band_id'], 'appraisals_org_cycle_band_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appraisals', function (Blueprint $table): void {
            $table->dropIndex('appraisals_org_cycle_band_fk_idx');
        });
    }
};

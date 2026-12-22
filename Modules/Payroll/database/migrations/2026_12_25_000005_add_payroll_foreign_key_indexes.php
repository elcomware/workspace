<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->index(['organization_id', 'decided_by'], 'payslips_org_decided_by_fk_idx');
            $table->index(['organization_id', 'prepared_by'], 'payslips_org_prepared_by_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropIndex('payslips_org_decided_by_fk_idx');
            $table->dropIndex('payslips_org_prepared_by_fk_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_runs', function (Blueprint $table): void {
            $table->string('reference', 40)->nullable()->after('id');
            $table->unique(['organization_id', 'reference'], 'pay_runs_org_reference_unique');
        });

        Schema::table('payslips', function (Blueprint $table): void {
            $table->string('reference', 40)->nullable()->after('id');
            $table->unique(['organization_id', 'reference'], 'payslips_org_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table): void {
            $table->dropUnique('payslips_org_reference_unique');
            $table->dropColumn('reference');
        });

        Schema::table('pay_runs', function (Blueprint $table): void {
            $table->dropUnique('pay_runs_org_reference_unique');
            $table->dropColumn('reference');
        });
    }
};

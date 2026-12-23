<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('b4w_company_versions', function (Blueprint $table): void {
            $table->string('presentation_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('b4w_company_versions', function (Blueprint $table): void {
            $table->dropColumn('presentation_reason');
        });
    }
};

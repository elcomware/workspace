<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The receipt number now comes from the numbering service; what the person writes
        // (a bank or mobile-money transfer reference) is kept here.
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('external_reference', 80)->nullable()->after('reference');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('external_reference');
        });
    }
};

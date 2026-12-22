<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->foreignId('approval_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('purchase_orders')->whereNull('approval_id')->exists()) {
            throw new RuntimeException('Cannot make approval mandatory while unsubmitted drafts exist.');
        }
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->foreignId('approval_id')->nullable(false)->change();
        });
    }
};

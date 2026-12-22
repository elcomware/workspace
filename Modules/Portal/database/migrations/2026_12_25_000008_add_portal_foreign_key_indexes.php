<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_access', function (Blueprint $table): void {
            $table->index(['user_id'], 'portal_access_user_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('portal_access', function (Blueprint $table): void {
            $table->dropIndex('portal_access_user_fk_idx');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_guest_challenges', function (Blueprint $table): void {
            $table->index('registered_user_id', 'commerce_guest_registered_user_idx');
        });
    }

    public function down(): void
    {
        Schema::table('commerce_guest_challenges', function (Blueprint $table): void {
            $table->dropIndex('commerce_guest_registered_user_idx');
        });
    }
};

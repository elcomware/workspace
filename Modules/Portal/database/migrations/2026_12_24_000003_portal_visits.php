<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_access', fn (Blueprint $t) => $t->timestampTz('last_visited_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('portal_access', fn (Blueprint $t) => $t->dropColumn('last_visited_at'));
    }
};

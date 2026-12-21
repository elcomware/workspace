<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['tasks', 'sprints'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->json('work_details')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['tasks', 'sprints'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('work_details'));
        }
    }
};

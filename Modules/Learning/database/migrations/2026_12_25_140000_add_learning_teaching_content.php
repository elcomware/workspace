<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_curriculum_translations', function (Blueprint $table): void {
            $table->json('content')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('learning_curriculum_translations')->whereNotNull('content')->exists()) {
            throw new RuntimeException('Teaching content exists; restore a reviewed backup before rollback.');
        }
        Schema::table('learning_curriculum_translations', function (Blueprint $table): void {
            $table->dropColumn('content');
        });
    }
};

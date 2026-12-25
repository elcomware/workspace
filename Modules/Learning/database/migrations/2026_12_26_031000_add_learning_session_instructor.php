<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('instructor_id')->nullable();
            $table->index(['organization_id', 'instructor_id']);
            $table->foreign(['organization_id', 'instructor_id'], 'learning_session_instructor_fk')->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('learning_sessions', function (Blueprint $table): void {
            $table->dropForeign('learning_session_instructor_fk');
            $table->dropIndex(['organization_id', 'instructor_id']);
            $table->dropColumn('instructor_id');
        });
    }
};

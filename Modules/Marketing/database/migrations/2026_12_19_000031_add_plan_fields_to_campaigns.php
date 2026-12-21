<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            // Planned → Ready → Complete, as in the campaign planner.
            $table->string('status', 16)->default('planned');
            // Content item the campaign promotes (a Publishing page, referenced by id only).
            $table->unsignedBigInteger('article_id')->nullable();

            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table): void {
            $table->dropIndex(['organization_id', 'status']);
            $table->dropColumn(['status', 'article_id']);
        });
    }
};

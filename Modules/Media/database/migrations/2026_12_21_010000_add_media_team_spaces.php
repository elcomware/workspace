<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_libraries', function (Blueprint $table): void {
            $table->string('team_icon', 32)->nullable();
            $table->timestampTz('archived_at')->nullable();
        });
        Schema::create('media_space_members', function (Blueprint $table): void {
            $table->foreignId('organization_id');
            $table->foreignId('library_id');
            $table->foreignId('member_id');
            $table->enum('role', ['viewer', 'contributor', 'manager']);
            $table->primary(['library_id', 'member_id']);
            $table->foreign(['organization_id', 'library_id'])->references(['organization_id', 'id'])->on('media_libraries')->cascadeOnDelete();
            $table->foreign(['organization_id', 'member_id'])->references(['organization_id', 'id'])->on('memberships')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_space_members');
        Schema::table('media_libraries', fn (Blueprint $table) => $table->dropColumn(['team_icon', 'archived_at']));
    }
};

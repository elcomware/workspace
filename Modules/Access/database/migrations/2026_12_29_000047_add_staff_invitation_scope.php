<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table): void {
            $table->foreignId('unit_id')->nullable();
            $table->foreignId('team_id')->nullable();
            // Scoped tokens deliberately cannot be redeemed by an older release.
            $table->char('scoped_token_hash', 64)->nullable()->unique();
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'team_id']);
            $table->foreign(['organization_id', 'unit_id'])->references(['organization_id', 'id'])->on('units')->restrictOnDelete();
            $table->foreign(['organization_id', 'team_id'])->references(['organization_id', 'id'])->on('teams')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Preserve scoped evidence and fail closed on older application versions.
    }
};

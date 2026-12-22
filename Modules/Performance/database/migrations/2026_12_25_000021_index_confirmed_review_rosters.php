<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_roster_proposals', function (Blueprint $table): void {
            $table->index(['organization_id', 'confirmed_by', 'preview_hash', 'id'], 'roster_proposal_reopen_idx');
        });
    }

    public function down(): void
    {
        Schema::table('review_roster_proposals', function (Blueprint $table): void {
            $table->dropIndex('roster_proposal_reopen_idx');
        });
    }
};

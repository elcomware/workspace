<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('review_roster_proposals', function (Blueprint $table): void {
            $table->foreignId('previous_id')->nullable();
            $table->index(['organization_id', 'previous_id'], 'roster_proposal_previous_idx');
            $table->foreign(['organization_id', 'previous_id'], 'roster_proposal_previous_fk')->references(['organization_id', 'id'])->on('review_roster_proposals')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('review_roster_proposals', function (Blueprint $table): void {
            $table->dropForeign('roster_proposal_previous_fk');
            $table->dropIndex('roster_proposal_previous_idx');
            $table->dropColumn('previous_id');
        });
    }
};

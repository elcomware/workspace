<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_transaction_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('bank_transaction_id');
            $table->foreignId('journal_line_id');
            $table->foreignId('matched_by');
            $table->timestampTz('matched_at');

            $table->unique(['organization_id', 'id'], 'bank_match_org_id_unique');
            $table->unique(['organization_id', 'bank_transaction_id'], 'bank_match_transaction_unique');
            $table->unique(['organization_id', 'journal_line_id'], 'bank_match_line_unique');
            $table->index(['organization_id', 'matched_by'], 'bank_match_actor_index');
            $table->foreign(['organization_id', 'bank_transaction_id'], 'bank_match_transaction_fk')
                ->references(['organization_id', 'id'])->on('bank_transactions')->restrictOnDelete();
            $table->foreign(['organization_id', 'journal_line_id'], 'bank_match_line_fk')
                ->references(['organization_id', 'id'])->on('journal_lines')->restrictOnDelete();
            $table->foreign(['organization_id', 'matched_by'], 'bank_match_actor_fk')
                ->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Compatibility pointers remain intact as legacy links under the previous release.
        Schema::dropIfExists('bank_transaction_matches');
    }
};

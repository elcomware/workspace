<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_entries', function (Blueprint $table): void {
            // Transaction type chosen in the journal form ("Operating expense", "Buy equipment"…).
            $table->string('kind', 60)->nullable();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('recorded_by')->nullable();
            $table->index(['organization_id', 'recorded_by']);
            $table->foreign(['organization_id', 'recorded_by'])->references(['organization_id', 'id'])->on('memberships')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['organization_id', 'recorded_by']);
            $table->dropIndex(['organization_id', 'recorded_by']);
            $table->dropColumn('recorded_by');
        });

        Schema::table('journal_entries', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};

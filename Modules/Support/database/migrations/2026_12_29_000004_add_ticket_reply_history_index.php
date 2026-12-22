<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_replies', function (Blueprint $table): void {
            $table->index(['organization_id', 'ticket_id', 'created_at', 'id'], 'ticket_reply_history_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_replies', function (Blueprint $table): void {
            $table->dropIndex('ticket_reply_history_order_idx');
        });
    }
};

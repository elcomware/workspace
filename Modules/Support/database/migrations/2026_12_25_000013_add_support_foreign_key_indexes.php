<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->index(['sender_id'], 'messages_sender_fk_idx');
        });
        Schema::table('ticket_reads', function (Blueprint $table): void {
            $table->index(['member_id'], 'ticket_reads_member_fk_idx');
        });
        Schema::table('ticket_replies', function (Blueprint $table): void {
            $table->index(['member_id'], 'ticket_replies_member_fk_idx');
        });
        Schema::table('tickets', function (Blueprint $table): void {
            $table->index(['organization_id', 'project_id', 'access_id'], 'tickets_org_project_access_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropIndex('messages_sender_fk_idx');
        });
        Schema::table('ticket_reads', function (Blueprint $table): void {
            $table->dropIndex('ticket_reads_member_fk_idx');
        });
        Schema::table('ticket_replies', function (Blueprint $table): void {
            $table->dropIndex('ticket_replies_member_fk_idx');
        });
        Schema::table('tickets', function (Blueprint $table): void {
            $table->dropIndex('tickets_org_project_access_fk_idx');
        });
    }
};

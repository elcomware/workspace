<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_replies', function (Blueprint $t) {
            $t->boolean('internal')->default(false);
            $t->json('attachments')->nullable();
            $t->foreignId('member_id')->nullable()->constrained('memberships')->nullOnDelete();
        });
        Schema::create('ticket_reads', function (Blueprint $t) {
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('memberships')->cascadeOnDelete();
            $t->timestampTz('read_at');
            $t->primary(['ticket_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_reads');
        Schema::table('ticket_replies', function (Blueprint $t) {
            $t->dropConstrainedForeignId('member_id');
            $t->dropColumn(['internal', 'attachments']);
        });
    }
};

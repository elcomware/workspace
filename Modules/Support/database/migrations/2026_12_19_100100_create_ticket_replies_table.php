<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Replies on a support request, from the team or the client. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('ticket_id');
            $table->string('author', 160);
            $table->boolean('from_client')->default(false);
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index(['organization_id', 'ticket_id']);
            $table->foreign(['organization_id', 'ticket_id'])
                ->references(['organization_id', 'id'])
                ->on('tickets')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_replies');
    }
};

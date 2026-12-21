<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('title', 180);
            $table->string('contact_name', 160);
            $table->string('channel', 24);
            $table->string('contact', 254);
            $table->string('topic', 120)->nullable();
            $table->string('stage', 48)->nullable();
            $table->text('summary')->nullable();
            $table->string('next_action', 240)->nullable();
            $table->foreignId('owner_id')->nullable();
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'title', 'contact']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('conversation_id');
            $table->string('direction', 16);
            $table->text('body');
            $table->foreignId('author_id')->nullable();
            $table->timestampTz('sent_at');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'conversation_id', 'sent_at']);
            $table->index(['organization_id', 'author_id']);
            $table->foreign(['organization_id', 'conversation_id'])
                ->references(['organization_id', 'id'])
                ->on('conversations')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'author_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
    }
};

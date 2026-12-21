<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_queue', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('recipient', 254);
            $table->foreignId('sender_id');
            $table->timestampTz('send_after');
            $table->timestampTz('sent_at')->nullable();
            $table->string('status', 24);
            $table->string('provider_ref', 160)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'sender_id']);

            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('document_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'sender_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id');
            $table->string('title', 180);
            $table->text('body');
            $table->string('link', 512)->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'member_id']);

            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('mail_queue');
    }
};

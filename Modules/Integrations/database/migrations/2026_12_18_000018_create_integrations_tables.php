<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('provider', 40);
            $table->string('name', 100);
            $table->string('secret_reference', 240);
            $table->string('status', 24);
            $table->foreignId('owner_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'provider', 'name']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('sync_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('integration_id');
            $table->string('external_key', 180);
            $table->string('direction', 16);
            $table->string('topic', 96);
            $table->integer('attempts');
            $table->string('status', 24);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->string('error_code', 64)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'integration_id', 'external_key', 'direction']);
            $table->foreign(['organization_id', 'integration_id'])
                ->references(['organization_id', 'id'])
                ->on('integrations')
                ->restrictOnDelete();
        });

        Schema::create('external_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('integration_id');
            $table->foreignId('task_id');
            $table->string('external_id', 160);
            $table->timestampTz('synced_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'integration_id', 'external_id']);
            $table->index(['organization_id', 'task_id']);
            $table->foreign(['organization_id', 'integration_id'])
                ->references(['organization_id', 'id'])
                ->on('integrations')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'task_id'])
                ->references(['organization_id', 'id'])
                ->on('tasks')
                ->restrictOnDelete();
        });

        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('topic', 120);
            $table->uuid('event_key');
            $table->jsonb('payload');
            $table->timestampTz('queued_at');
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
        Schema::dropIfExists('external_tasks');
        Schema::dropIfExists('sync_events');
        Schema::dropIfExists('integrations');
    }
};

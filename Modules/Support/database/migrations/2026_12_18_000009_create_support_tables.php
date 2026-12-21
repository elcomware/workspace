<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->string('subject', 180);
            $table->string('visibility', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('thread_id');
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampTz('sent_at');
            $table->foreignId('attachment_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'thread_id']);
            $table->index(['organization_id', 'sender_id']);
            $table->index(['organization_id', 'attachment_id']);

            $table->foreign(['organization_id', 'thread_id'])
                ->references(['organization_id', 'id'])
                ->on('threads')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'attachment_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('access_id')->nullable();
            $table->foreignId('assigned_to')->nullable();
            $table->string('subject', 200);
            $table->text('details');
            $table->smallInteger('priority');
            $table->string('status', 24);
            $table->timestampTz('respond_by')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'access_id']);
            $table->index(['organization_id', 'assigned_to']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'access_id'], 'tickets_access_fk')
                ->references(['organization_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id', 'access_id'], 'tickets_project_access_fk')
                ->references(['organization_id', 'project_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'assigned_to'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('threads');
    }
};

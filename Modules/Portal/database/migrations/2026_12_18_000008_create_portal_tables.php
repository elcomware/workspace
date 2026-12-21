<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_access', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id');
            $table->foreignId('contact_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('can_approve');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'id']);
            $table->unique(['organization_id', 'project_id', 'user_id']);
            $table->index(['organization_id', 'contact_id']);
            $table->index(['organization_id', 'user_id']);

            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'contact_id'])
                ->references(['organization_id', 'id'])
                ->on('contacts')
                ->restrictOnDelete();
        });

        Schema::create('client_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreignId('access_id');
            $table->string('decision', 24);
            $table->text('comment')->nullable();
            $table->timestampTz('decided_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'access_id']);
            $table->index(['organization_id', 'access_id']);

            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('deliverable_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'access_id'])
                ->references(['organization_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_decisions');
        Schema::dropIfExists('portal_access');
    }
};

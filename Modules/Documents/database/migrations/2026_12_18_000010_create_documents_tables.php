<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name', 140);
            $table->foreignId('logo_id')->nullable();
            $table->foreignId('letterhead_id')->nullable();
            $table->text('footer');
            $table->jsonb('colors');
            $table->jsonb('typography');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'logo_id']);
            $table->index(['organization_id', 'letterhead_id']);

            $table->foreign(['organization_id', 'logo_id'], 'brand_profiles_logo_fk')
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'letterhead_id'], 'brand_profiles_letterhead_fk')
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id');
            $table->string('kind', 32);
            $table->string('name', 140);
            $table->integer('revision');
            $table->jsonb('layout');
            $table->jsonb('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'name', 'revision']);
            $table->index(['organization_id', 'brand_id']);

            $table->foreign(['organization_id', 'brand_id'])
                ->references(['organization_id', 'id'])
                ->on('brand_profiles')
                ->restrictOnDelete();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->nullable();
            $table->foreignId('project_id')->nullable();
            $table->foreignId('account_id')->nullable();
            $table->foreignId('owner_id');
            $table->string('kind', 32);
            $table->string('title', 220);
            $table->string('status', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'template_id']);
            $table->index(['organization_id', 'project_id']);
            $table->index(['organization_id', 'account_id']);
            $table->index(['organization_id', 'owner_id']);

            $table->foreign(['organization_id', 'template_id'])
                ->references(['organization_id', 'id'])
                ->on('templates')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'project_id'])
                ->references(['organization_id', 'id'])
                ->on('projects')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'account_id'])
                ->references(['organization_id', 'id'])
                ->on('accounts')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('document_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_id');
            $table->integer('revision');
            $table->foreignId('editor_id');
            $table->jsonb('content');
            $table->foreignId('output_id')->nullable();
            $table->foreignId('approval_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'document_id', 'revision']);
            $table->index(['organization_id', 'editor_id']);
            $table->index(['organization_id', 'output_id']);
            $table->index(['organization_id', 'approval_id']);

            $table->foreign(['organization_id', 'document_id'])
                ->references(['organization_id', 'id'])
                ->on('documents')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'editor_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'output_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('templates');
        Schema::dropIfExists('brand_profiles');
    }
};

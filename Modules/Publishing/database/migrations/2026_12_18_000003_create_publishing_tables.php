<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('tag', 35);
            $table->enum('direction', ['ltr', 'rtl']);
            $table->char('currency', 3);
            $table->string('timezone', 64);
            $table->string('decimal_mark', 8);
            $table->string('group_mark', 8);
            $table->smallInteger('precision_digits');
            $table->string('date_pattern', 64);
            $table->string('percent_pattern', 48);
            $table->foreignId('fallback_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'tag']);
            $table->index(['organization_id', 'fallback_id']);
            $table->foreign(['organization_id', 'fallback_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
        });

        Schema::create('sites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('hostname', 253);
            $table->foreignId('default_locale_id');
            $table->string('name', 120);
            $table->jsonb('contacts');
            $table->jsonb('social_links');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'hostname']);
            $table->index(['organization_id', 'default_locale_id']);
            $table->foreign(['organization_id', 'default_locale_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
        });

        Schema::create('site_locales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id');
            $table->foreignId('locale_id');
            $table->boolean('enabled');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'site_id', 'locale_id']);
            $table->index(['organization_id', 'locale_id']);
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'locale_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
        });

        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id');
            $table->foreignId('parent_id')->nullable();
            $table->string('kind', 32);
            $table->string('internal_name', 180);
            $table->string('template', 64);
            $table->foreignId('author_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'site_id', 'id']);
            $table->index(['organization_id', 'site_id']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'author_id']);
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_id'])
                ->references(['organization_id', 'id'])
                ->on('pages')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'site_id', 'parent_id'])
                ->references(['organization_id', 'site_id', 'id'])
                ->on('pages');
            $table->foreign(['organization_id', 'author_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('page_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id');
            $table->foreignId('page_id');
            $table->foreignId('locale_id');
            $table->string('path', 512);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'site_id', 'locale_id', 'path']);
            $table->unique(['organization_id', 'page_id', 'locale_id']);
            $table->index(['organization_id', 'locale_id']);
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'page_id'])
                ->references(['organization_id', 'id'])
                ->on('pages')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'locale_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'site_id', 'page_id'])
                ->references(['organization_id', 'site_id', 'id'])
                ->on('pages');
            $table->foreign(['organization_id', 'site_id', 'locale_id'])
                ->references(['organization_id', 'site_id', 'locale_id'])
                ->on('site_locales');
        });

        Schema::create('page_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('route_id');
            $table->integer('revision');
            $table->string('title', 200);
            $table->string('description', 320)->nullable();
            $table->enum('status', ['draft', 'review', 'scheduled', 'published', 'archived']);
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('author_id');
            $table->foreignId('review_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'route_id', 'revision']);
            $table->index(['organization_id', 'author_id']);
            $table->index(['organization_id', 'review_id']);
            $table->foreign(['organization_id', 'route_id'])
                ->references(['organization_id', 'id'])
                ->on('page_routes')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'author_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'review_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
        });

        Schema::create('content_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->integer('position');
            $table->string('kind', 40);
            $table->jsonb('settings');
            $table->jsonb('body');
            $table->foreignId('media_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'position']);
            $table->index(['organization_id', 'media_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('page_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'media_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('menus', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id');
            $table->foreignId('locale_id');
            $table->string('placement', 40);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'site_id', 'locale_id', 'placement']);
            $table->index(['organization_id', 'locale_id']);
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'locale_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
        });

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('menu_id');
            $table->foreignId('parent_id')->nullable();
            $table->string('label', 100);
            $table->integer('position');
            $table->string('icon', 60)->nullable();
            $table->foreignId('route_id')->nullable();
            $table->string('external_url', 2048)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'menu_id', 'id']);
            $table->index(['organization_id', 'menu_id']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'route_id']);
            $table->foreign(['organization_id', 'menu_id'])
                ->references(['organization_id', 'id'])
                ->on('menus')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_id'])
                ->references(['organization_id', 'id'])
                ->on('menu_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'menu_id', 'parent_id'])
                ->references(['organization_id', 'menu_id', 'id'])
                ->on('menu_items');
            $table->foreign(['organization_id', 'route_id'])
                ->references(['organization_id', 'id'])
                ->on('page_routes')
                ->restrictOnDelete();
        });

        Schema::create('resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreignId('asset_id');
            $table->string('kind', 32);
            $table->string('download_name', 180);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'asset_id']);
            $table->index(['organization_id', 'asset_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('page_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'asset_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('questionnaires', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('title', 160);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'version_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('page_versions')
                ->restrictOnDelete();
        });

        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('questionnaire_id');
            $table->string('prompt', 500);
            $table->string('kind', 24);
            $table->jsonb('choices')->nullable();
            $table->integer('position');
            $table->boolean('required');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'questionnaire_id', 'position']);
            $table->foreign(['organization_id', 'questionnaire_id'])
                ->references(['organization_id', 'id'])
                ->on('questionnaires')
                ->restrictOnDelete();
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE locales ADD CONSTRAINT locales_precision_check CHECK (precision_digits BETWEEN 0 AND 10)');
            DB::statement('ALTER TABLE pages ADD CONSTRAINT pages_parent_not_self_check CHECK (parent_id <> id)');
            DB::statement('ALTER TABLE menu_items ADD CONSTRAINT menu_items_parent_target_check CHECK (parent_id <> id AND num_nonnulls(route_id, external_url) <= 1)');
            DB::statement("CREATE UNIQUE INDEX published_per_route ON page_versions (organization_id, route_id) WHERE status = 'published'");
        } elseif ($driver === 'sqlite') {
            DB::statement("CREATE UNIQUE INDEX published_per_route ON page_versions (organization_id, route_id) WHERE status = 'published'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('questions');
        Schema::dropIfExists('questionnaires');
        Schema::dropIfExists('resources');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('content_blocks');
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('page_routes');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('site_locales');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('locales');
    }
};

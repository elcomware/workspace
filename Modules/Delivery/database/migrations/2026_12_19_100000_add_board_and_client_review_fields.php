<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Delivery\Actions\EnsureStandardLanes;

/**
 * Delivery desk (v11): project stage, scope notes and client review switch,
 * named sprints, task blockers, link/description versions with a client
 * review status and comments, and the five standard board lanes for every
 * existing project.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->string('stage', 24)->default('Discover');
            $table->text('description')->nullable();
            $table->boolean('client_access')->default(false);
        });

        Schema::table('sprints', function (Blueprint $table): void {
            $table->string('name', 60)->nullable();
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->string('blocked', 300)->nullable();
        });

        Schema::table('deliverable_versions', function (Blueprint $table): void {
            $table->string('url', 1200)->nullable();
            $table->text('description')->nullable();
            $table->string('review_status', 24)->default('pending');
        });

        // A link or a description is a version too; the file is optional. Raw SQL on
        // PostgreSQL: the media_usage view depends on the column, so its type can't change.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE deliverable_versions ALTER COLUMN file_id DROP NOT NULL');
        } else {
            // SQLite rebuilds the table, which a view over it would block: set views aside meanwhile.
            $views = DB::select("select name, sql from sqlite_master where type = 'view'");
            foreach ($views as $view) {
                DB::statement('DROP VIEW "'.$view->name.'"');
            }
            Schema::table('deliverable_versions', function (Blueprint $table): void {
                $table->foreignId('file_id')->nullable()->change();
            });
            foreach ($views as $view) {
                DB::statement($view->sql);
            }
        }

        Schema::create('version_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('author', 160);
            $table->boolean('from_client')->default(false);
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->index(['organization_id', 'version_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('deliverable_versions')
                ->cascadeOnDelete();
        });

        DB::table('projects')->where('status', 'active')->update(['stage' => 'Develop']);
        DB::table('projects')->whereIn('status', ['completed', 'closed'])->update(['stage' => 'Complete']);

        $lanes = new EnsureStandardLanes;
        foreach (DB::table('projects')->get(['id', 'organization_id']) as $project) {
            $lanes->handle((int) $project->organization_id, (int) $project->id);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('version_comments');
        Schema::table('deliverable_versions', function (Blueprint $table): void {
            $table->dropColumn(['url', 'description', 'review_status']);
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('blocked');
        });
        Schema::table('sprints', function (Blueprint $table): void {
            $table->dropColumn('name');
        });
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropColumn(['stage', 'description', 'client_access']);
        });
    }
};

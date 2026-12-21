<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_libraries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('code', 48);
            $table->string('title', 160);
            $table->enum('classification', ['internal', 'restricted', 'publishable', 'client']);
            $table->foreignId('owner_id');
            $table->integer('default_retention_days')->nullable();
            $table->unsignedBigInteger('quota_bytes')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'code']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->foreignId('parent_id')->nullable();
            $table->string('name', 180);
            $table->integer('position');
            $table->boolean('inherit_access');
            $table->foreignId('created_by');
            $table->timestampTz('trashed_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'library_id', 'id']);
            $table->index(['organization_id', 'library_id']);
            $table->index(['organization_id', 'parent_id']);
            $table->index(['organization_id', 'created_by']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'parent_id'])
                ->references(['organization_id', 'id'])
                ->on('media_folders')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'parent_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_folders');
            $table->foreign(['organization_id', 'created_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement(<<<'SQL'
ALTER TABLE media_libraries
    ADD CONSTRAINT media_libraries_quota_retention_check
        CHECK (quota_bytes > 0 AND default_retention_days >= 0)
SQL);
            DB::statement(<<<'SQL'
ALTER TABLE media_folders
    ADD CONSTRAINT media_folders_parent_not_self_check
        CHECK (parent_id <> id),
    ADD CONSTRAINT media_folders_name_position_check
        CHECK (length(btrim(name)) > 0 AND position >= 0)
SQL);
            DB::statement(<<<'SQL'
CREATE UNIQUE INDEX media_active_folder
    ON media_folders (organization_id, library_id, parent_id, lower(name))
    NULLS NOT DISTINCT
    WHERE trashed_at IS NULL
SQL);
        } elseif ($driver === 'sqlite') {
            DB::statement(<<<'SQL'
CREATE UNIQUE INDEX media_active_folder
    ON media_folders (organization_id, library_id, coalesce(parent_id, 0), lower(name))
    WHERE trashed_at IS NULL
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('media_folders');
        Schema::dropIfExists('media_libraries');
    }
};

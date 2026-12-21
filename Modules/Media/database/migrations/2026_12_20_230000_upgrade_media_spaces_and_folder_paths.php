<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_libraries', function (Blueprint $table): void {
            if (! Schema::hasColumn('media_libraries', 'module')) {
                $table->string('module', 48)->nullable()->after('title');
            }
            if (! Schema::hasColumn('media_libraries', 'visibility')) {
                $table->string('visibility', 24)->default('private')->after('classification');
            }
            if (! Schema::hasColumn('media_libraries', 'restricted_root')) {
                $table->boolean('restricted_root')->default(false)->after('visibility');
            }
            if (! Schema::hasColumn('media_libraries', 'folder_template')) {
                $table->json('folder_template')->nullable()->after('quota_bytes');
            }
            if (! Schema::hasColumn('media_libraries', 'scope_type')) {
                $table->string('scope_type', 48)->nullable()->after('folder_template');
            }
            if (! Schema::hasColumn('media_libraries', 'scope_id')) {
                $table->unsignedBigInteger('scope_id')->nullable()->after('scope_type');
            }
        });

        Schema::table('media_folders', function (Blueprint $table): void {
            if (! Schema::hasColumn('media_folders', 'path')) {
                $table->string('path', 1024)->default('/')->after('parent_id');
            }
            if (! Schema::hasColumn('media_folders', 'depth')) {
                $table->unsignedSmallInteger('depth')->default(0)->after('path');
            }
        });

        Schema::table('media_folders', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'path'], 'media_folders_path_idx');
        });

        Schema::table('assets', function (Blueprint $table): void {
            if (! Schema::hasColumn('assets', 'ulid')) {
                $table->string('ulid', 26)->nullable()->after('object_key');
            }
            $table->index(['organization_id', 'sha256'], 'assets_org_sha256_idx');
        });

        // Backfill visibility on existing publishable spaces.
        DB::table('media_libraries')
            ->where('classification', 'publishable')
            ->update(['visibility' => 'public-capable']);

        // Backfill materialised path and depth on all existing folders.
        $rows = DB::table('media_folders')->orderBy('id')->get(['id', 'parent_id']);
        $parents = [];
        foreach ($rows as $row) {
            $parents[(int) $row->id] = $row->parent_id !== null ? (int) $row->parent_id : null;
        }
        foreach (array_keys($parents) as $id) {
            $chain = [$id];
            $cursor = $parents[$id];
            $guard = 0;
            while ($cursor !== null && $guard++ < 32) {
                if (in_array($cursor, $chain, true)) {
                    break;
                }
                array_unshift($chain, $cursor);
                $cursor = $parents[$cursor] ?? null;
            }
            DB::table('media_folders')->where('id', $id)->update([
                'path' => '/'.implode('/', $chain).'/',
                'depth' => max(0, count($chain) - 1),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            $table->dropIndex('assets_org_sha256_idx');
            if (Schema::hasColumn('assets', 'ulid')) {
                $table->dropColumn('ulid');
            }
        });

        Schema::table('media_folders', function (Blueprint $table): void {
            $table->dropIndex('media_folders_path_idx');
            foreach (['path', 'depth'] as $col) {
                if (Schema::hasColumn('media_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('media_libraries', function (Blueprint $table): void {
            foreach (['module', 'visibility', 'restricted_root', 'folder_template', 'scope_type', 'scope_id'] as $col) {
                if (Schema::hasColumn('media_libraries', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

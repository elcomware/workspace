<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_offerings', function (Blueprint $table): void {
            $table->unsignedInteger('lesson_count')->nullable();
        });
        DB::table('learning_offerings as o')->join('learning_curriculum_releases as r', fn ($join) => $join->on('o.organization_id', 'r.organization_id')->on('o.release_id', 'r.id'))
            ->select('o.id', 'o.course_node_id', 'r.snapshot')->chunkById(25, function ($rows): void {
                foreach ($rows as $row) {
                    $nodes = json_decode($row->snapshot, true, 512, JSON_THROW_ON_ERROR);
                    $scope = [];
                    $count = 0;
                    foreach ($nodes as $entry) {
                        if ($entry['id'] === (int) $row->course_node_id || ($entry['parent_id'] !== null && isset($scope[$entry['parent_id']]))) {
                            $scope[$entry['id']] = true;
                            if ($entry['kind'] === 'lesson') {
                                $count++;
                            }
                        }
                    }
                    DB::table('learning_offerings')->where('id', $row->id)->update(['lesson_count' => $count > 0 ? $count : null]);
                }
            }, 'o.id', 'id');
        Schema::create('learning_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('grant_id');
            $table->unsignedBigInteger('node_id');
            $table->timestampTz('completed_at');
            $table->unique(['organization_id', 'grant_id', 'node_id'], 'learning_progress_once');
            $table->index(['organization_id', 'node_id']);
            $table->foreign(['organization_id', 'grant_id'], 'learning_progress_grant_fk')->references(['organization_id', 'id'])->on('learning_grants')->restrictOnDelete();
            $table->foreign(['organization_id', 'node_id'], 'learning_progress_node_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('learning_progress')->exists()) {
            throw new RuntimeException('Learning progress exists; restore a reviewed backup before rollback.');
        }
        Schema::dropIfExists('learning_progress');
        Schema::table('learning_offerings', fn (Blueprint $table) => $table->dropColumn('lesson_count'));
    }
};

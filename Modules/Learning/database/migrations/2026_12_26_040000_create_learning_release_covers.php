<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_release_covers', function (Blueprint $table): void {
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('release_id');
            $table->unsignedBigInteger('node_id');
            $table->string('locale', 24);
            $table->unsignedBigInteger('asset_id');
            $table->unique(['organization_id', 'release_id', 'node_id', 'locale'], 'learning_release_cover_once');
            $table->index(['organization_id', 'node_id'], 'learning_release_cover_node');
            $table->foreign(['organization_id', 'release_id'], 'learning_release_cover_release_fk')->references(['organization_id', 'id'])->on('learning_curriculum_releases')->restrictOnDelete();
            $table->foreign(['organization_id', 'node_id'], 'learning_release_cover_node_fk')->references(['organization_id', 'id'])->on('learning_curriculum_nodes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('learning_release_covers')->exists()) {
            throw new RuntimeException('Published cover history must be retained.');
        }
        Schema::dropIfExists('learning_release_covers');
    }
};

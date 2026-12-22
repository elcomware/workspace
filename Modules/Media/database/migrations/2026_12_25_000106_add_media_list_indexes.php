<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_items', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'folder_id', 'trashed_at', 'title', 'id'], 'media_items_folder_live_title_order_idx');
            $table->index(['library_id', 'trashed_at', 'updated_at', 'id'], 'media_items_library_live_updated_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('media_items', function (Blueprint $table): void {
            $table->dropIndex('media_items_library_live_updated_order_idx');
            $table->dropIndex('media_items_folder_live_title_order_idx');
        });
    }
};

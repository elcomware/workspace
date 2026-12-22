<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->index(['organization_id', 'menu_id', 'parent_id'], 'menu_items_org_menu_parent_fk_idx');
        });
        Schema::table('page_routes', function (Blueprint $table): void {
            $table->index(['organization_id', 'site_id', 'page_id'], 'page_routes_org_site_page_fk_idx');
        });
        Schema::table('pages', function (Blueprint $table): void {
            $table->index(['organization_id', 'site_id', 'parent_id'], 'pages_org_site_parent_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropIndex('menu_items_org_menu_parent_fk_idx');
        });
        Schema::table('page_routes', function (Blueprint $table): void {
            $table->dropIndex('page_routes_org_site_page_fk_idx');
        });
        Schema::table('pages', function (Blueprint $table): void {
            $table->dropIndex('pages_org_site_parent_fk_idx');
        });
    }
};

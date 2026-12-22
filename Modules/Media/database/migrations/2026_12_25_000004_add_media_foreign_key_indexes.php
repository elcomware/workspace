<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_events', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'item_id'], 'media_events_org_library_item_fk_idx');
        });
        Schema::table('media_filing_rules', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'folder_id'], 'media_filing_rules_org_library_folder_fk_idx');
        });
        Schema::table('media_folders', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'parent_id'], 'media_folders_org_library_parent_fk_idx');
        });
        Schema::table('media_grants', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'folder_id'], 'media_grants_org_library_folder_fk_idx');
            $table->index(['organization_id', 'library_id', 'item_id'], 'media_grants_org_library_item_fk_idx');
        });
        Schema::table('media_items', function (Blueprint $table): void {
            $table->index(['organization_id', 'id', 'current_version_id'], 'media_items_org_id_current_version_fk_idx');
        });
        Schema::table('media_public_copies', function (Blueprint $table): void {
            $table->index(['item_id'], 'media_public_copies_item_fk_idx');
            $table->index(['library_id'], 'media_public_copies_library_fk_idx');
        });
        Schema::table('media_publications', function (Blueprint $table): void {
            $table->index(['organization_id', 'version_id', 'attachment_id'], 'media_publications_org_version_attachment_fk_idx');
            $table->index(['organization_id', 'version_id', 'rendition_id'], 'media_publications_org_version_rendition_fk_idx');
            $table->index(['organization_id', 'version_id', 'rights_id'], 'media_publications_org_version_rights_fk_idx');
        });
        Schema::table('media_space_members', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id'], 'media_space_members_org_library_fk_idx');
            $table->index(['organization_id', 'member_id'], 'media_space_members_org_member_fk_idx');
        });
        Schema::table('media_uploads', function (Blueprint $table): void {
            $table->index(['organization_id', 'library_id', 'folder_id', 'target_id'], 'media_uploads_org_library_folder_target_fk_idx');
        });
    }

    public function down(): void
    {
        Schema::table('media_events', function (Blueprint $table): void {
            $table->dropIndex('media_events_org_library_item_fk_idx');
        });
        Schema::table('media_filing_rules', function (Blueprint $table): void {
            $table->dropIndex('media_filing_rules_org_library_folder_fk_idx');
        });
        Schema::table('media_folders', function (Blueprint $table): void {
            $table->dropIndex('media_folders_org_library_parent_fk_idx');
        });
        Schema::table('media_grants', function (Blueprint $table): void {
            $table->dropIndex('media_grants_org_library_folder_fk_idx');
            $table->dropIndex('media_grants_org_library_item_fk_idx');
        });
        Schema::table('media_items', function (Blueprint $table): void {
            $table->dropIndex('media_items_org_id_current_version_fk_idx');
        });
        Schema::table('media_public_copies', function (Blueprint $table): void {
            $table->dropIndex('media_public_copies_item_fk_idx');
            $table->dropIndex('media_public_copies_library_fk_idx');
        });
        Schema::table('media_publications', function (Blueprint $table): void {
            $table->dropIndex('media_publications_org_version_attachment_fk_idx');
            $table->dropIndex('media_publications_org_version_rendition_fk_idx');
            $table->dropIndex('media_publications_org_version_rights_fk_idx');
        });
        Schema::table('media_space_members', function (Blueprint $table): void {
            $table->dropIndex('media_space_members_org_library_fk_idx');
            $table->dropIndex('media_space_members_org_member_fk_idx');
        });
        Schema::table('media_uploads', function (Blueprint $table): void {
            $table->dropIndex('media_uploads_org_library_folder_target_fk_idx');
        });
    }
};

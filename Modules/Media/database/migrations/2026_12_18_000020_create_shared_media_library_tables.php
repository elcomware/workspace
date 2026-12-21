<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_filing_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->string('module', 48);
            $table->string('collection', 64);
            $table->foreignId('folder_id');
            $table->jsonb('allowed_types');
            $table->bigInteger('max_bytes');
            $table->integer('max_files')->nullable();
            $table->boolean('approval_required');
            $table->string('version_policy', 24);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'library_id', 'module', 'collection']);
            $table->index(['organization_id', 'folder_id']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'folder_id'])
                ->references(['organization_id', 'id'])
                ->on('media_folders')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'folder_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_folders');
        });

        Schema::create('media_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->foreignId('folder_id');
            $table->string('title', 240);
            $table->string('kind', 32);
            $table->foreignId('owner_id');
            $table->string('status', 24);
            $table->uuid('public_id');
            $table->date('retain_until')->nullable();
            $table->timestampTz('trashed_at')->nullable();
            $table->foreignId('trashed_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'library_id', 'id']);
            $table->unique(['organization_id', 'library_id', 'folder_id', 'id']);
            $table->unique(['organization_id', 'public_id']);
            $table->index(['organization_id', 'library_id']);
            $table->index(['organization_id', 'folder_id']);
            $table->index(['organization_id', 'owner_id']);
            $table->index(['organization_id', 'trashed_by']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'folder_id'])
                ->references(['organization_id', 'id'])
                ->on('media_folders')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'folder_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_folders');
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'trashed_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_uploads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->foreignId('folder_id');
            $table->foreignId('target_id')->nullable();
            $table->foreignId('requested_by')->nullable();
            $table->foreignId('portal_id')->nullable();
            $table->char('submission_hash', 64)->nullable();
            $table->string('staging_key', 512);
            $table->string('client_name', 255);
            $table->string('declared_type', 127);
            $table->bigInteger('expected_bytes');
            $table->bigInteger('received_bytes');
            $table->string('status', 24);
            $table->timestampTz('expires_at');
            $table->timestampTz('finished_at')->nullable();
            $table->foreignId('result_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'staging_key']);
            $table->index(['organization_id', 'library_id']);
            $table->index(['organization_id', 'folder_id']);
            $table->index(['organization_id', 'target_id']);
            $table->index(['organization_id', 'requested_by']);
            $table->index(['organization_id', 'portal_id']);
            $table->index(['organization_id', 'result_id']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'folder_id'])
                ->references(['organization_id', 'id'])
                ->on('media_folders')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'folder_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_folders');
            $table->foreign(['organization_id', 'target_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'folder_id', 'target_id'])
                ->references(['organization_id', 'library_id', 'folder_id', 'id'])
                ->on('media_items');
            $table->foreign(['organization_id', 'requested_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'portal_id'])
                ->references(['organization_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'result_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_upload_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('upload_id');
            $table->integer('part_number');
            $table->bigInteger('byte_count');
            $table->string('etag', 180);
            $table->timestampTz('received_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'upload_id', 'part_number']);
            $table->foreign(['organization_id', 'upload_id'])
                ->references(['organization_id', 'id'])
                ->on('media_uploads')
                ->restrictOnDelete();
        });

        Schema::create('media_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('asset_id');
            $table->string('engine', 80);
            $table->string('signature_version', 80);
            $table->string('result', 24);
            $table->timestampTz('scanned_at');
            $table->string('details', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'asset_id']);
            $table->foreign(['organization_id', 'asset_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id');
            $table->foreignId('asset_id');
            $table->integer('revision');
            $table->string('change_note', 500)->nullable();
            $table->integer('width_px')->nullable();
            $table->integer('height_px')->nullable();
            $table->bigInteger('duration_ms')->nullable();
            $table->integer('pages')->nullable();
            $table->jsonb('metadata');
            $table->foreignId('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'item_id', 'id']);
            $table->unique(['organization_id', 'item_id', 'revision']);
            $table->unique(['organization_id', 'asset_id']);
            $table->index(['organization_id', 'created_by']);
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'asset_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'created_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::table('media_items', function (Blueprint $table): void {
            $table->foreignId('current_version_id')->nullable()->after('trashed_by');
            $table->foreign(['organization_id', 'id', 'current_version_id'], 'media_items_current_version_fk')
                ->references(['organization_id', 'item_id', 'id'])
                ->on('media_versions');
        });

        Schema::create('media_renditions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreignId('asset_id');
            $table->string('preset', 64);
            $table->string('job_status', 24);
            $table->integer('width_px')->nullable();
            $table->integer('height_px')->nullable();
            $table->timestampTz('generated_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'preset']);
            $table->unique(['organization_id', 'asset_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'asset_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreignId('locale_id');
            $table->string('title', 240);
            $table->string('alt_text', 1000)->nullable();
            $table->boolean('decorative');
            $table->text('caption')->nullable();
            $table->foreignId('transcript_id')->nullable();
            $table->foreignId('subtitles_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'locale_id']);
            $table->index(['organization_id', 'locale_id']);
            $table->index(['organization_id', 'transcript_id']);
            $table->index(['organization_id', 'subtitles_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'locale_id'])
                ->references(['organization_id', 'id'])
                ->on('locales')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'transcript_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'subtitles_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('label', 100);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'label']);
        });

        Schema::create('media_item_tags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id');
            $table->foreignId('tag_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'item_id', 'tag_id']);
            $table->index(['organization_id', 'tag_id']);
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'tag_id'])
                ->references(['organization_id', 'id'])
                ->on('media_tags')
                ->restrictOnDelete();
        });

        Schema::create('media_collections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('title', 180);
            $table->foreignId('owner_id');
            $table->string('description', 500)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'owner_id']);
            $table->foreign(['organization_id', 'owner_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_collection_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('collection_id');
            $table->foreignId('item_id');
            $table->integer('position');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'collection_id', 'item_id']);
            $table->index(['organization_id', 'item_id']);
            $table->foreign(['organization_id', 'collection_id'])
                ->references(['organization_id', 'id'])
                ->on('media_collections')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
        });

        Schema::create('media_grants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->foreignId('folder_id')->nullable();
            $table->foreignId('item_id')->nullable();
            $table->foreignId('member_id')->nullable();
            $table->foreignId('role_id')->nullable();
            $table->foreignId('team_id')->nullable();
            $table->foreignId('unit_id')->nullable();
            $table->string('action', 32);
            $table->string('effect', 8);
            $table->foreignId('granted_by');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'library_id']);
            $table->index(['organization_id', 'folder_id']);
            $table->index(['organization_id', 'item_id']);
            $table->index(['organization_id', 'member_id']);
            $table->index(['organization_id', 'role_id']);
            $table->index(['organization_id', 'team_id']);
            $table->index(['organization_id', 'unit_id']);
            $table->index(['organization_id', 'granted_by']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'folder_id'])
                ->references(['organization_id', 'id'])
                ->on('media_folders')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'folder_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_folders');
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'item_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_items');
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'role_id'])
                ->references(['organization_id', 'id'])
                ->on('roles')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'team_id'])
                ->references(['organization_id', 'id'])
                ->on('teams')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'unit_id'])
                ->references(['organization_id', 'id'])
                ->on('units')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'granted_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_rights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('rights_holder', 200);
            $table->string('license', 120);
            $table->text('permitted_use');
            $table->boolean('public_use');
            $table->foreignId('evidence_id')->nullable();
            $table->date('starts');
            $table->date('ends')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'id']);
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'evidence_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('subject_ref', 100);
            $table->string('purpose', 180);
            $table->foreignId('evidence_id');
            $table->timestampTz('obtained_at');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'evidence_id']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'evidence_id'])
                ->references(['organization_id', 'id'])
                ->on('assets')
                ->restrictOnDelete();
        });

        Schema::create('media_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->string('mediable_type', 48);
            $table->bigInteger('mediable_id');
            $table->string('collection', 64);
            $table->integer('position');
            $table->foreignId('attached_by')->nullable();
            $table->string('label_override', 240)->nullable();
            $table->jsonb('crop')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'version_id', 'id']);
            $table->unique(['organization_id', 'mediable_type', 'mediable_id', 'collection', 'position'], 'media_attachments_slot_unique');
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'attached_by']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'attached_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('attachment_id');
            $table->foreignId('version_id');
            $table->foreignId('rendition_id');
            $table->foreignId('site_id');
            $table->foreignId('rights_id');
            $table->foreignId('approval_id');
            $table->foreignId('published_by');
            $table->string('public_path', 512);
            $table->timestampTz('published_at');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'site_id', 'public_path']);
            $table->index(['organization_id', 'attachment_id']);
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'rendition_id']);
            $table->index(['organization_id', 'rights_id']);
            $table->index(['organization_id', 'approval_id']);
            $table->index(['organization_id', 'published_by']);
            $table->foreign(['organization_id', 'attachment_id'])
                ->references(['organization_id', 'id'])
                ->on('media_attachments')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id', 'attachment_id'], 'media_pub_ver_attach_fk')
                ->references(['organization_id', 'version_id', 'id'])
                ->on('media_attachments');
            $table->foreign(['organization_id', 'rendition_id'])
                ->references(['organization_id', 'id'])
                ->on('media_renditions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id', 'rendition_id'], 'media_pub_ver_rend_fk')
                ->references(['organization_id', 'version_id', 'id'])
                ->on('media_renditions');
            $table->foreign(['organization_id', 'site_id'])
                ->references(['organization_id', 'id'])
                ->on('sites')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'rights_id'])
                ->references(['organization_id', 'id'])
                ->on('media_rights')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'version_id', 'rights_id'], 'media_pub_ver_rights_fk')
                ->references(['organization_id', 'version_id', 'id'])
                ->on('media_rights');
            $table->foreign(['organization_id', 'approval_id'])
                ->references(['organization_id', 'id'])
                ->on('approval_requests')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'published_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('version_id');
            $table->foreignId('portal_id')->nullable();
            $table->foreignId('issued_by');
            $table->char('token_hash', 64);
            $table->timestampTz('expires_at');
            $table->integer('download_limit')->nullable();
            $table->integer('downloads');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->unique(['organization_id', 'token_hash']);
            $table->index(['organization_id', 'version_id']);
            $table->index(['organization_id', 'portal_id']);
            $table->index(['organization_id', 'issued_by']);
            $table->foreign(['organization_id', 'version_id'])
                ->references(['organization_id', 'id'])
                ->on('media_versions')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'portal_id'])
                ->references(['organization_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'issued_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_holds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('item_id');
            $table->string('reason', 500);
            $table->foreignId('placed_by');
            $table->timestampTz('placed_at');
            $table->foreignId('released_by')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'item_id']);
            $table->index(['organization_id', 'placed_by']);
            $table->index(['organization_id', 'released_by']);
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'placed_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'released_by'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
        });

        Schema::create('media_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('library_id');
            $table->foreignId('item_id')->nullable();
            $table->foreignId('member_id')->nullable();
            $table->foreignId('portal_id')->nullable();
            $table->string('action', 40);
            $table->string('outcome', 24);
            $table->uuid('request_id');
            $table->timestampTz('occurred_at');
            $table->jsonb('context')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'id']);
            $table->index(['organization_id', 'library_id']);
            $table->index(['organization_id', 'item_id']);
            $table->index(['organization_id', 'member_id']);
            $table->index(['organization_id', 'portal_id']);
            $table->foreign(['organization_id', 'library_id'])
                ->references(['organization_id', 'id'])
                ->on('media_libraries')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'item_id'])
                ->references(['organization_id', 'id'])
                ->on('media_items')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'library_id', 'item_id'])
                ->references(['organization_id', 'library_id', 'id'])
                ->on('media_items');
            $table->foreign(['organization_id', 'member_id'])
                ->references(['organization_id', 'id'])
                ->on('memberships')
                ->restrictOnDelete();
            $table->foreign(['organization_id', 'portal_id'])
                ->references(['organization_id', 'id'])
                ->on('portal_access')
                ->restrictOnDelete();
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement(<<<'SQL'
ALTER TABLE media_items
    ADD CONSTRAINT media_items_status_check
        CHECK (status IN ('draft','processing','ready','blocked','archived','trashed')),
    ADD CONSTRAINT media_items_ready_version_check
        CHECK (status <> 'ready' OR current_version_id IS NOT NULL)
SQL);
            DB::statement(<<<'SQL'
ALTER TABLE media_filing_rules
    ADD CONSTRAINT media_filing_rules_limits_check
        CHECK (max_bytes > 0 AND max_files > 0 AND jsonb_typeof(allowed_types) = 'array'),
    ADD CONSTRAINT media_filing_rules_version_policy_check
        CHECK (version_policy IN ('pinned','latest_approved'))
SQL);
            DB::statement(<<<'SQL'
ALTER TABLE media_uploads
    ADD CONSTRAINT media_uploads_principal_check
        CHECK (num_nonnulls(requested_by, portal_id, submission_hash) = 1),
    ADD CONSTRAINT media_uploads_bytes_check
        CHECK (expected_bytes > 0 AND received_bytes BETWEEN 0 AND expected_bytes),
    ADD CONSTRAINT media_uploads_status_check
        CHECK (status IN ('pending','uploading','quarantined','scanning','accepted','rejected','expired'))
SQL);
            DB::statement('ALTER TABLE media_upload_parts ADD CONSTRAINT media_upload_parts_pos_check CHECK (part_number > 0 AND byte_count > 0)');
            DB::statement(<<<'SQL'
ALTER TABLE media_versions
    ADD CONSTRAINT media_versions_revision_check CHECK (revision > 0),
    ADD CONSTRAINT media_versions_dims_check CHECK (width_px > 0 AND height_px > 0 AND duration_ms >= 0 AND pages > 0)
SQL);
            DB::statement('ALTER TABLE media_translations ADD CONSTRAINT media_translations_alt_check CHECK (NOT decorative OR alt_text IS NULL)');
            DB::statement(<<<'SQL'
ALTER TABLE media_grants
    ADD CONSTRAINT media_grants_principal_scope_check
        CHECK (num_nonnulls(member_id, role_id, team_id, unit_id) = 1 AND num_nonnulls(folder_id, item_id) <= 1),
    ADD CONSTRAINT media_grants_effect_window_check
        CHECK (effect IN ('allow','deny') AND ends_at > starts_at),
    ADD CONSTRAINT media_grants_action_check
        CHECK (action IN ('list','preview','download','upload','edit','create_folder','move','attach','version','publish','share','trash','restore','purge','manage_access'))
SQL);
            DB::statement('ALTER TABLE media_rights ADD CONSTRAINT media_rights_dates_check CHECK (ends >= starts)');
            DB::statement(<<<'SQL'
ALTER TABLE media_attachments
    ADD CONSTRAINT media_attachments_pos_check CHECK (position >= 0 AND mediable_id > 0),
    ADD CONSTRAINT media_attachments_type_check CHECK (mediable_type IN ('content_block','resource','offer','campaign','membership','opportunity','proposal','contract','project','task','deliverable_version','message','ticket','document_version','application','employment_contract','onboarding_task','payslip','goal_evidence','measurement','invoice','voucher','report_run'))
SQL);
            DB::statement('ALTER TABLE media_publications ADD CONSTRAINT media_publications_expiry_check CHECK (expires_at > published_at)');
            DB::statement('ALTER TABLE media_shares ADD CONSTRAINT media_shares_downloads_check CHECK (downloads >= 0 AND download_limit > 0 AND downloads <= download_limit)');
            DB::statement('ALTER TABLE media_holds ADD CONSTRAINT media_holds_release_check CHECK ((released_by IS NULL) = (released_at IS NULL) AND released_at >= placed_at)');

            DB::statement('CREATE INDEX media_browse ON media_items (organization_id, folder_id, lower(title)) WHERE trashed_at IS NULL');
            DB::statement('CREATE INDEX media_acl ON media_grants (organization_id, library_id, action) WHERE revoked_at IS NULL');
            DB::statement('CREATE INDEX media_expiry ON media_uploads (expires_at) WHERE finished_at IS NULL');
        }

        $cast = $driver === 'pgsql' ? '::text' : '';
        $directPointers = [
            ['member_profiles', 'photo_id'],
            ['content_blocks', 'media_id'],
            ['resources', 'asset_id'],
            ['contracts', 'agreement_id'],
            ['deliverable_versions', 'file_id'],
            ['messages', 'attachment_id'],
            ['brand_profiles', 'logo_id'],
            ['brand_profiles', 'letterhead_id'],
            ['document_versions', 'output_id'],
            ['applications', 'cv_id'],
            ['employment_contracts', 'signed_copy_id'],
            ['onboarding_tasks', 'evidence_id'],
            ['payslips', 'pdf_id'],
            ['measurements', 'evidence_id'],
            ['goal_evidence', 'file_id'],
            ['review_decisions', 'evidence_id'],
            ['report_runs', 'file_id'],
        ];

        $unions = [];
        foreach ($directPointers as [$table, $column]) {
            $unions[] = "SELECT d.organization_id, a.id AS asset_id, v.item_id, v.id AS version_id, '{$table}'{$cast} AS source_type, d.id AS source_id, '{$column}'{$cast} AS slot FROM {$table} d JOIN assets a ON a.organization_id = d.organization_id AND a.id = d.{$column} LEFT JOIN media_versions v ON v.organization_id = a.organization_id AND v.asset_id = a.id";
        }
        $unions[] = 'SELECT m.organization_id, v.asset_id, v.item_id, v.id AS version_id, m.mediable_type AS source_type, m.mediable_id AS source_id, m.collection AS slot FROM media_attachments m JOIN media_versions v ON v.organization_id = m.organization_id AND v.id = m.version_id';

        DB::statement('CREATE VIEW media_usage AS '.implode(' UNION ALL ', $unions));
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS media_usage');
        Schema::dropIfExists('media_events');
        Schema::dropIfExists('media_holds');
        Schema::dropIfExists('media_shares');
        Schema::dropIfExists('media_publications');
        Schema::dropIfExists('media_attachments');
        Schema::dropIfExists('media_consents');
        Schema::dropIfExists('media_rights');
        Schema::dropIfExists('media_grants');
        Schema::dropIfExists('media_collection_entries');
        Schema::dropIfExists('media_collections');
        Schema::dropIfExists('media_item_tags');
        Schema::dropIfExists('media_tags');
        Schema::dropIfExists('media_translations');
        Schema::dropIfExists('media_renditions');

        if (Schema::hasColumn('media_items', 'current_version_id')) {
            Schema::table('media_items', function (Blueprint $table): void {
                $table->dropForeign('media_items_current_version_fk');
                $table->dropColumn('current_version_id');
            });
        }

        Schema::dropIfExists('media_versions');
        Schema::dropIfExists('media_scans');
        Schema::dropIfExists('media_upload_parts');
        Schema::dropIfExists('media_uploads');
        Schema::dropIfExists('media_items');
        Schema::dropIfExists('media_filing_rules');
    }
};

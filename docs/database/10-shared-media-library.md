# Shared media library

[Database guide](README.md)

Status — Implemented by the [Media migrations](../../Modules/Media/database/migrations) (`2026_12_17_000002_create_media_libraries_and_folders.php` and `2026_12_18_000020_create_shared_media_library_tables.php`). All 22 tables and the `media_usage` view are installed.

[media_libraries](10-shared-media-library.md#media_libraries) · [media_folders](10-shared-media-library.md#media_folders) · [media_filing_rules](10-shared-media-library.md#media_filing_rules) · [media_items](10-shared-media-library.md#media_items) · [media_uploads](10-shared-media-library.md#media_uploads) · [media_upload_parts](10-shared-media-library.md#media_upload_parts) · [media_scans](10-shared-media-library.md#media_scans) · [media_versions](10-shared-media-library.md#media_versions) · [media_renditions](10-shared-media-library.md#media_renditions) · [media_translations](10-shared-media-library.md#media_translations) · [media_tags](10-shared-media-library.md#media_tags) · [media_item_tags](10-shared-media-library.md#media_item_tags) · [media_collections](10-shared-media-library.md#media_collections) · [media_collection_entries](10-shared-media-library.md#media_collection_entries) · [media_grants](10-shared-media-library.md#media_grants) · [media_rights](10-shared-media-library.md#media_rights) · [media_consents](10-shared-media-library.md#media_consents) · [media_attachments](10-shared-media-library.md#media_attachments) · [media_publications](10-shared-media-library.md#media_publications) · [media_shares](10-shared-media-library.md#media_shares) · [media_holds](10-shared-media-library.md#media_holds) · [media_events](10-shared-media-library.md#media_events)

## media_libraries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(48) | required | — |
| `title` | character varying(160) | required | — |
| `classification` | character varying(24) | required | — |
| `owner_id` | bigint | required | — |
| `default_retention_days` | integer | optional | — |
| `quota_bytes` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((quota_bytes > 0) AND (default_retention_days >= 0)))`
- `CHECK (((classification)::text = ANY ((ARRAY['internal'::character varying, 'restricted'::character varying, 'publishable'::character varying, 'client'::character varying])::text[])))`
- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_events](10-shared-media-library.md#media_events) · [media_filing_rules](10-shared-media-library.md#media_filing_rules) · [media_folders](10-shared-media-library.md#media_folders) · [media_grants](10-shared-media-library.md#media_grants) · [media_items](10-shared-media-library.md#media_items) · [media_uploads](10-shared-media-library.md#media_uploads)

## media_folders

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `name` | character varying(180) | required | — |
| `position` | integer | required | — |
| `inherit_access` | boolean | required | — |
| `created_by` | bigint | required | — |
| `trashed_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `CHECK (((length(btrim((name)::text)) > 0) AND ("position" >= 0)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, library_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, created_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, parent_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, library_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, parent_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_filing_rules](10-shared-media-library.md#media_filing_rules) · [media_folders](10-shared-media-library.md#media_folders) · [media_grants](10-shared-media-library.md#media_grants) · [media_items](10-shared-media-library.md#media_items) · [media_uploads](10-shared-media-library.md#media_uploads)

## media_filing_rules

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `module` | character varying(48) | required | — |
| `collection` | character varying(64) | required | — |
| `folder_id` | bigint | required | — |
| `allowed_types` | jsonb | required | — |
| `max_bytes` | bigint | required | — |
| `max_files` | integer | optional | — |
| `approval_required` | boolean | required | — |
| `version_policy` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((max_bytes > 0) AND (max_files > 0) AND (jsonb_typeof(allowed_types) = 'array'::text)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, library_id, module, collection)`
- `PRIMARY KEY (id)`
- `CHECK (((version_policy)::text = ANY ((ARRAY['pinned'::character varying, 'latest_approved'::character varying])::text[])))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, library_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION

## media_items

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `folder_id` | bigint | required | — |
| `title` | character varying(240) | required | — |
| `kind` | character varying(32) | required | — |
| `owner_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `public_id` | uuid | required | — |
| `retain_until` | date | optional | — |
| `trashed_at` | timestamp with time zone | optional | — |
| `trashed_by` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |
| `current_version_id` | bigint | optional | — |

### Keys and checks

- `CHECK ((((status)::text <> 'ready'::text) OR (current_version_id IS NOT NULL)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, library_id, folder_id, id)`
- `UNIQUE (organization_id, library_id, id)`
- `UNIQUE (organization_id, public_id)`
- `PRIMARY KEY (id)`
- `CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'processing'::character varying, 'ready'::character varying, 'blocked'::character varying, 'archived'::character varying, 'trashed'::character varying])::text[])))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, id, current_version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, item_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, library_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, trashed_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_collection_entries](10-shared-media-library.md#media_collection_entries) · [media_events](10-shared-media-library.md#media_events) · [media_grants](10-shared-media-library.md#media_grants) · [media_holds](10-shared-media-library.md#media_holds) · [media_item_tags](10-shared-media-library.md#media_item_tags) · [media_uploads](10-shared-media-library.md#media_uploads) · [media_versions](10-shared-media-library.md#media_versions)

## media_uploads

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `folder_id` | bigint | required | — |
| `target_id` | bigint | optional | — |
| `requested_by` | bigint | optional | — |
| `portal_id` | bigint | optional | — |
| `submission_hash` | character(64) | optional | — |
| `staging_key` | character varying(512) | required | — |
| `client_name` | character varying(255) | required | — |
| `declared_type` | character varying(127) | required | — |
| `expected_bytes` | bigint | required | — |
| `received_bytes` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `expires_at` | timestamp with time zone | required | — |
| `finished_at` | timestamp with time zone | optional | — |
| `result_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((num_nonnulls(requested_by, portal_id, submission_hash) = 1))`
- `CHECK (((expected_bytes > 0) AND ((received_bytes >= 0) AND (received_bytes <= expected_bytes))))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, staging_key)`
- `PRIMARY KEY (id)`
- `CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'uploading'::character varying, 'quarantined'::character varying, 'scanning'::character varying, 'accepted'::character varying, 'rejected'::character varying, 'expired'::character varying])::text[])))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, library_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, library_id, folder_id, target_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, library_id, folder_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, portal_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, requested_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, result_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, target_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_upload_parts](10-shared-media-library.md#media_upload_parts)

## media_upload_parts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `upload_id` | bigint | required | — |
| `part_number` | integer | required | — |
| `byte_count` | bigint | required | — |
| `etag` | character varying(180) | required | — |
| `received_at` | timestamp with time zone | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((part_number > 0) AND (byte_count > 0)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, upload_id, part_number)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, upload_id` → [media_uploads](10-shared-media-library.md#media_uploads) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_scans

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `asset_id` | bigint | required | — |
| `engine` | character varying(80) | required | — |
| `signature_version` | character varying(80) | required | — |
| `result` | character varying(24) | required | — |
| `scanned_at` | timestamp with time zone | required | — |
| `details` | character varying(500) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, asset_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_versions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `item_id` | bigint | required | — |
| `asset_id` | bigint | required | — |
| `revision` | integer | required | — |
| `change_note` | character varying(500) | optional | — |
| `width_px` | integer | optional | — |
| `height_px` | integer | optional | — |
| `duration_ms` | bigint | optional | — |
| `pages` | integer | optional | — |
| `metadata` | jsonb | required | — |
| `created_by` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((width_px > 0) AND (height_px > 0) AND (duration_ms >= 0) AND (pages > 0)))`
- `UNIQUE (organization_id, asset_id)`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, item_id, id)`
- `UNIQUE (organization_id, item_id, revision)`
- `PRIMARY KEY (id)`
- `CHECK ((revision > 0))`

### Foreign keys

- `organization_id, asset_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..1 children per parent · delete RESTRICT
- `organization_id, created_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_attachments](10-shared-media-library.md#media_attachments) · [media_consents](10-shared-media-library.md#media_consents) · [media_items](10-shared-media-library.md#media_items) · [media_publications](10-shared-media-library.md#media_publications) · [media_renditions](10-shared-media-library.md#media_renditions) · [media_rights](10-shared-media-library.md#media_rights) · [media_shares](10-shared-media-library.md#media_shares) · [media_translations](10-shared-media-library.md#media_translations)

## media_renditions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `asset_id` | bigint | required | — |
| `preset` | character varying(64) | required | — |
| `job_status` | character varying(24) | required | — |
| `width_px` | integer | optional | — |
| `height_px` | integer | optional | — |
| `generated_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, asset_id)`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, id)`
- `UNIQUE (organization_id, version_id, preset)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, asset_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..1 children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_publications](10-shared-media-library.md#media_publications)

## media_translations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `locale_id` | bigint | required | — |
| `title` | character varying(240) | required | — |
| `alt_text` | character varying(1000) | optional | — |
| `decorative` | boolean | required | — |
| `caption` | text | optional | — |
| `transcript_id` | bigint | optional | — |
| `subtitles_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((NOT decorative) OR (alt_text IS NULL)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, locale_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, locale_id` → [locales](02-publishing-and-service-catalogue.md#locales) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, subtitles_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, transcript_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_tags

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `label` | character varying(100) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, label)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_item_tags](10-shared-media-library.md#media_item_tags)

## media_item_tags

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `item_id` | bigint | required | — |
| `tag_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, item_id, tag_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, tag_id` → [media_tags](10-shared-media-library.md#media_tags) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_collections

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `title` | character varying(180) | required | — |
| `owner_id` | bigint | required | — |
| `description` | character varying(500) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_collection_entries](10-shared-media-library.md#media_collection_entries)

## media_collection_entries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `collection_id` | bigint | required | — |
| `item_id` | bigint | required | — |
| `position` | integer | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, collection_id, item_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, collection_id` → [media_collections](10-shared-media-library.md#media_collections) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_grants

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `folder_id` | bigint | optional | — |
| `item_id` | bigint | optional | — |
| `member_id` | bigint | optional | — |
| `role_id` | bigint | optional | — |
| `team_id` | bigint | optional | — |
| `unit_id` | bigint | optional | — |
| `action` | character varying(32) | required | — |
| `effect` | character varying(8) | required | — |
| `granted_by` | bigint | required | — |
| `starts_at` | timestamp with time zone | required | — |
| `ends_at` | timestamp with time zone | optional | — |
| `revoked_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((action)::text = ANY ((ARRAY['list'::character varying, 'preview'::character varying, 'download'::character varying, 'upload'::character varying, 'edit'::character varying, 'create_folder'::character varying, 'move'::character varying, 'attach'::character varying, 'version'::character varying, 'publish'::character varying, 'share'::character varying, 'trash'::character varying, 'restore'::character varying, 'purge'::character varying, 'manage_access'::character varying])::text[])))`
- `CHECK (((num_nonnulls(member_id, role_id, team_id, unit_id) = 1) AND (num_nonnulls(folder_id, item_id) <= 1)))`
- `CHECK ((((effect)::text = ANY ((ARRAY['allow'::character varying, 'deny'::character varying])::text[])) AND (ends_at > starts_at)))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, granted_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, folder_id` → [media_folders](10-shared-media-library.md#media_folders) `organization_id, library_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, library_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, library_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, role_id` → [roles](01-access-and-governance.md#roles) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, team_id` → [teams](01-access-and-governance.md#teams) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## media_rights

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `rights_holder` | character varying(200) | required | — |
| `license` | character varying(120) | required | — |
| `permitted_use` | text | required | — |
| `public_use` | boolean | required | — |
| `evidence_id` | bigint | optional | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `revoked_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, evidence_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_publications](10-shared-media-library.md#media_publications)

## media_consents

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `subject_ref` | character varying(100) | required | — |
| `purpose` | character varying(180) | required | — |
| `evidence_id` | bigint | required | — |
| `obtained_at` | timestamp with time zone | required | — |
| `expires_at` | timestamp with time zone | optional | — |
| `withdrawn_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, evidence_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_attachments

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `mediable_type` | character varying(48) | required | — |
| `mediable_id` | bigint | required | — |
| `collection` | character varying(64) | required | — |
| `position` | integer | required | — |
| `attached_by` | bigint | optional | — |
| `label_override` | character varying(240) | optional | — |
| `crop` | jsonb | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((("position" >= 0) AND (mediable_id > 0)))`
- `CHECK (((mediable_type)::text = ANY ((ARRAY['content_block'::character varying, 'resource'::character varying, 'offer'::character varying, 'campaign'::character varying, 'membership'::character varying, 'opportunity'::character varying, 'proposal'::character varying, 'contract'::character varying, 'project'::character varying, 'task'::character varying, 'deliverable_version'::character varying, 'message'::character varying, 'ticket'::character varying, 'document_version'::character varying, 'application'::character varying, 'employment_contract'::character varying, 'onboarding_task'::character varying, 'payslip'::character varying, 'goal_evidence'::character varying, 'measurement'::character varying, 'invoice'::character varying, 'voucher'::character varying, 'report_run'::character varying])::text[])))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, mediable_type, mediable_id, collection, "position")`
- `UNIQUE (organization_id, version_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, attached_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_publications](10-shared-media-library.md#media_publications)

## media_publications

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `attachment_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `rendition_id` | bigint | required | — |
| `site_id` | bigint | required | — |
| `rights_id` | bigint | required | — |
| `approval_id` | bigint | required | — |
| `published_by` | bigint | required | — |
| `public_path` | character varying(512) | required | — |
| `published_at` | timestamp with time zone | required | — |
| `expires_at` | timestamp with time zone | optional | — |
| `withdrawn_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((expires_at > published_at))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, site_id, public_path)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, attachment_id` → [media_attachments](10-shared-media-library.md#media_attachments) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, published_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, rendition_id` → [media_renditions](10-shared-media-library.md#media_renditions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, rights_id` → [media_rights](10-shared-media-library.md#media_rights) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id, attachment_id` → [media_attachments](10-shared-media-library.md#media_attachments) `organization_id, version_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id, rendition_id` → [media_renditions](10-shared-media-library.md#media_renditions) `organization_id, version_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, version_id, rights_id` → [media_rights](10-shared-media-library.md#media_rights) `organization_id, version_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION

## media_shares

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `portal_id` | bigint | optional | — |
| `issued_by` | bigint | required | — |
| `token_hash` | character(64) | required | — |
| `expires_at` | timestamp with time zone | required | — |
| `download_limit` | integer | optional | — |
| `downloads` | integer | required | — |
| `revoked_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((downloads >= 0) AND (download_limit > 0) AND (downloads <= download_limit)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, token_hash)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, issued_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, portal_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [media_versions](10-shared-media-library.md#media_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## media_holds

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `item_id` | bigint | required | — |
| `reason` | character varying(500) | required | — |
| `placed_by` | bigint | required | — |
| `placed_at` | timestamp with time zone | required | — |
| `released_by` | bigint | optional | — |
| `released_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((((released_by IS NULL) = (released_at IS NULL)) AND (released_at >= placed_at)))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, placed_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, released_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## media_events

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `library_id` | bigint | required | — |
| `item_id` | bigint | optional | — |
| `member_id` | bigint | optional | — |
| `portal_id` | bigint | optional | — |
| `action` | character varying(40) | required | — |
| `outcome` | character varying(24) | required | — |
| `request_id` | uuid | required | — |
| `occurred_at` | timestamp with time zone | required | — |
| `context` | jsonb | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id` → [media_libraries](10-shared-media-library.md#media_libraries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, library_id, item_id` → [media_items](10-shared-media-library.md#media_items) `organization_id, library_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, portal_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

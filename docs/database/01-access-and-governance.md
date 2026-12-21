# Access and governance

[Database guide](README.md)

Status — Installed by the [Access](../../Modules/Access/database/migrations) and [Media](../../Modules/Media/database/migrations) migrations (`assets` is owned by Media; the other 13 tables are owned by Access).

[locations](01-access-and-governance.md#locations) · [units](01-access-and-governance.md#units) · [teams](01-access-and-governance.md#teams) · [team_members](01-access-and-governance.md#team_members) · [roles](01-access-and-governance.md#roles) · [permissions](01-access-and-governance.md#permissions) · [role_permissions](01-access-and-governance.md#role_permissions) · [role_assignments](01-access-and-governance.md#role_assignments) · [invitations](01-access-and-governance.md#invitations) · [assets](01-access-and-governance.md#assets) · [member_profiles](01-access-and-governance.md#member_profiles) · [audit_events](01-access-and-governance.md#audit_events) · [approval_requests](01-access-and-governance.md#approval_requests) · [approval_steps](01-access-and-governance.md#approval_steps)

## locations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(160) | required | — |
| `country` | character(2) | required | — |
| `city` | character varying(100) | required | — |
| `address` | character varying(300) | optional | — |
| `timezone` | character varying(64) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employees](06-people-and-recruitment.md#employees) · [fixed_assets](08-finance-and-operations.md#fixed_assets) · [units](01-access-and-governance.md#units)

## units

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `location_id` | bigint | optional | — |
| `code` | character varying(24) | required | — |
| `name` | character varying(140) | required | — |
| `lead_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, lead_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, location_id` → [locations](01-access-and-governance.md#locations) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, parent_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [annual_plans](07-strategy-and-performance.md#annual_plans) · [journal_lines](08-finance-and-operations.md#journal_lines) · [media_grants](10-shared-media-library.md#media_grants) · [positions](06-people-and-recruitment.md#positions) · [role_assignments](01-access-and-governance.md#role_assignments) · [teams](01-access-and-governance.md#teams) · [units](01-access-and-governance.md#units)

## teams

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `unit_id` | bigint | required | — |
| `name` | character varying(120) | required | — |
| `lead_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, unit_id, name)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, lead_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [media_grants](10-shared-media-library.md#media_grants) · [team_members](01-access-and-governance.md#team_members)

## team_members

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `team_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, team_id, member_id, starts)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, team_id` → [teams](01-access-and-governance.md#teams) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## roles

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(60) | required | — |
| `title` | character varying(120) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [invitations](01-access-and-governance.md#invitations) · [media_grants](10-shared-media-library.md#media_grants) · [project_members](04-delivery-and-client-portal.md#project_members) · [role_assignments](01-access-and-governance.md#role_assignments) · [role_permissions](01-access-and-governance.md#role_permissions)

## permissions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(96) | required | — |
| `description` | character varying(240) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [role_permissions](01-access-and-governance.md#role_permissions)

## role_permissions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `role_id` | bigint | required | — |
| `permission_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, role_id, permission_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, permission_id` → [permissions](01-access-and-governance.md#permissions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, role_id` → [roles](01-access-and-governance.md#roles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## role_assignments

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `role_id` | bigint | required | — |
| `unit_id` | bigint | optional | — |
| `granted_by` | bigint | required | — |
| `starts` | timestamp with time zone | required | — |
| `ends` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, member_id, role_id, starts)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, granted_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, role_id` → [roles](01-access-and-governance.md#roles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## invitations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `email` | character varying(254) | required | — |
| `role_id` | bigint | required | — |
| `token_hash` | character(64) | required | — |
| `expires_at` | timestamp with time zone | required | — |
| `accepted_at` | timestamp with time zone | optional | — |
| `invited_by` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, token_hash)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, invited_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, role_id` → [roles](01-access-and-governance.md#roles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## assets

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `disk` | character varying(48) | required | — |
| `object_key` | character varying(512) | required | — |
| `original_name` | character varying(255) | required | — |
| `media_type` | character varying(127) | required | — |
| `bytes` | bigint | required | — |
| `sha256` | character(64) | required | — |
| `scan_status` | character varying(24) | required | — |
| `uploaded_by` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((bytes >= 0))`
- `UNIQUE (organization_id, disk, object_key)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, uploaded_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [applications](06-people-and-recruitment.md#applications) · [brand_profiles](05-documents-and-communication.md#brand_profiles) · [content_blocks](02-publishing-and-service-catalogue.md#content_blocks) · [contracts](03-sales-and-relationships.md#contracts) · [deliverable_versions](04-delivery-and-client-portal.md#deliverable_versions) · [document_versions](05-documents-and-communication.md#document_versions) · [employment_contracts](06-people-and-recruitment.md#employment_contracts) · [goal_evidence](07-strategy-and-performance.md#goal_evidence) · [measurements](07-strategy-and-performance.md#measurements) · [media_consents](10-shared-media-library.md#media_consents) · [media_renditions](10-shared-media-library.md#media_renditions) · [media_rights](10-shared-media-library.md#media_rights) · [media_scans](10-shared-media-library.md#media_scans) · [media_translations](10-shared-media-library.md#media_translations) · [media_uploads](10-shared-media-library.md#media_uploads) · [media_versions](10-shared-media-library.md#media_versions) · [member_profiles](01-access-and-governance.md#member_profiles) · [messages](04-delivery-and-client-portal.md#messages) · [onboarding_tasks](06-people-and-recruitment.md#onboarding_tasks) · [payslips](06-people-and-recruitment.md#payslips) · [report_runs](09-technology-and-reporting.md#report_runs) · [resources](02-publishing-and-service-catalogue.md#resources) · [review_decisions](07-strategy-and-performance.md#review_decisions)

## member_profiles

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `photo_id` | bigint | optional | — |
| `display_name` | character varying(120) | required | — |
| `phone` | character varying(32) | optional | — |
| `bio` | character varying(1000) | optional | — |
| `theme` | character varying(12) | required | — |
| `notify` | jsonb | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, member_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..1 children per parent · delete RESTRICT
- `organization_id, photo_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## audit_events

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `actor_id` | bigint | optional | — |
| `action` | character varying(80) | required | — |
| `entity` | character varying(80) | required | — |
| `record_id` | bigint | optional | — |
| `request_id` | uuid | required | — |
| `occurred_at` | timestamp with time zone | required | — |
| `changes` | jsonb | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, actor_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## approval_requests

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `subject` | character varying(180) | required | — |
| `requested_by` | bigint | required | — |
| `requested_at` | timestamp with time zone | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, requested_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [applications](06-people-and-recruitment.md#applications) · [appraisals](07-strategy-and-performance.md#appraisals) · [approval_steps](01-access-and-governance.md#approval_steps) · [change_requests](04-delivery-and-client-portal.md#change_requests) · [document_versions](05-documents-and-communication.md#document_versions) · [leave_requests](06-people-and-recruitment.md#leave_requests) · [media_publications](10-shared-media-library.md#media_publications) · [page_versions](02-publishing-and-service-catalogue.md#page_versions) · [pay_runs](06-people-and-recruitment.md#pay_runs) · [project_baselines](04-delivery-and-client-portal.md#project_baselines) · [proposals](03-sales-and-relationships.md#proposals) · [purchase_orders](08-finance-and-operations.md#purchase_orders) · [time_entries](04-delivery-and-client-portal.md#time_entries) · [vouchers](08-finance-and-operations.md#vouchers)

## approval_steps

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `request_id` | bigint | required | — |
| `sequence` | integer | required | — |
| `approver_id` | bigint | required | — |
| `decision` | character varying(24) | required | — |
| `reason` | character varying(1000) | optional | — |
| `decided_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, request_id, sequence, approver_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approver_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, request_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

# Documents and communication

[Database guide](README.md)

Status — Installed by the [Documents](../../Modules/Documents/database/migrations) (4 tables) and [Communications](../../Modules/Communications/database/migrations) (2 tables) modules.

[brand_profiles](05-documents-and-communication.md#brand_profiles) · [templates](05-documents-and-communication.md#templates) · [documents](05-documents-and-communication.md#documents) · [document_versions](05-documents-and-communication.md#document_versions) · [mail_queue](05-documents-and-communication.md#mail_queue) · [notifications](05-documents-and-communication.md#notifications)

## brand_profiles

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(140) | required | — |
| `logo_id` | bigint | optional | — |
| `letterhead_id` | bigint | optional | — |
| `footer` | text | required | — |
| `colors` | jsonb | required | — |
| `typography` | jsonb | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, letterhead_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, logo_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [templates](05-documents-and-communication.md#templates)

## templates

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `brand_id` | bigint | required | — |
| `kind` | character varying(32) | required | — |
| `name` | character varying(140) | required | — |
| `revision` | integer | required | — |
| `layout` | jsonb | required | — |
| `body` | jsonb | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, name, revision)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, brand_id` → [brand_profiles](05-documents-and-communication.md#brand_profiles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [documents](05-documents-and-communication.md#documents)

## documents

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `template_id` | bigint | optional | — |
| `project_id` | bigint | optional | — |
| `account_id` | bigint | optional | — |
| `owner_id` | bigint | required | — |
| `kind` | character varying(32) | required | — |
| `title` | character varying(220) | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, template_id` → [templates](05-documents-and-communication.md#templates) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [document_versions](05-documents-and-communication.md#document_versions)

## document_versions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `document_id` | bigint | required | — |
| `revision` | integer | required | — |
| `editor_id` | bigint | required | — |
| `content` | jsonb | required | — |
| `output_id` | bigint | optional | — |
| `approval_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, document_id, revision)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, document_id` → [documents](05-documents-and-communication.md#documents) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, editor_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, output_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [job_offers](06-people-and-recruitment.md#job_offers) · [leave_requests](06-people-and-recruitment.md#leave_requests) · [mail_queue](05-documents-and-communication.md#mail_queue) · [review_decisions](07-strategy-and-performance.md#review_decisions)

## mail_queue

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `recipient` | character varying(254) | required | — |
| `sender_id` | bigint | required | — |
| `send_after` | timestamp with time zone | required | — |
| `sent_at` | timestamp with time zone | optional | — |
| `status` | character varying(24) | required | — |
| `provider_ref` | character varying(160) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, sender_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [document_versions](05-documents-and-communication.md#document_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## notifications

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `title` | character varying(180) | required | — |
| `body` | text | required | — |
| `link` | character varying(512) | optional | — |
| `read_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

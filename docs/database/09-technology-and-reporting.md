# Technology and reporting

[Database guide](README.md)

Status — Implemented by the [Integrations migration](../../Modules/Integrations/database/migrations/2026_12_18_000018_create_integrations_tables.php) and [Reporting migration](../../Modules/Reporting/database/migrations/2026_12_18_000019_create_reporting_tables.php).

[integrations](09-technology-and-reporting.md#integrations) · [sync_events](09-technology-and-reporting.md#sync_events) · [external_tasks](09-technology-and-reporting.md#external_tasks) · [outbox_events](09-technology-and-reporting.md#outbox_events) · [reports](09-technology-and-reporting.md#reports) · [report_runs](09-technology-and-reporting.md#report_runs)

## integrations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `provider` | character varying(40) | required | — |
| `name` | character varying(100) | required | — |
| `secret_reference` | character varying(240) | required | — |
| `status` | character varying(24) | required | — |
| `owner_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, provider, name)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [external_tasks](09-technology-and-reporting.md#external_tasks) · [sync_events](09-technology-and-reporting.md#sync_events)

## sync_events

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `integration_id` | bigint | required | — |
| `external_key` | character varying(180) | required | — |
| `direction` | character varying(16) | required | — |
| `topic` | character varying(96) | required | — |
| `attempts` | integer | required | — |
| `status` | character varying(24) | required | — |
| `next_attempt_at` | timestamp with time zone | optional | — |
| `error_code` | character varying(64) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, integration_id, external_key, direction)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, integration_id` → [integrations](09-technology-and-reporting.md#integrations) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## external_tasks

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `integration_id` | bigint | required | — |
| `task_id` | bigint | required | — |
| `external_id` | character varying(160) | required | — |
| `synced_at` | timestamp with time zone | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, integration_id, external_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, integration_id` → [integrations](09-technology-and-reporting.md#integrations) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, task_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## outbox_events

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `topic` | character varying(120) | required | — |
| `event_key` | uuid | required | — |
| `payload` | jsonb | required | — |
| `queued_at` | timestamp with time zone | required | — |
| `delivered_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, event_key)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## reports

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(140) | required | — |
| `owner_id` | bigint | required | — |
| `source` | character varying(80) | required | — |
| `chart_type` | character varying(40) | required | — |
| `filters` | jsonb | required | — |
| `scope` | character varying(32) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [report_runs](09-technology-and-reporting.md#report_runs)

## report_runs

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `report_id` | bigint | required | — |
| `requested_by` | bigint | required | — |
| `generated_at` | timestamp with time zone | required | — |
| `file_id` | bigint | optional | — |
| `parameters` | jsonb | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, file_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, report_id` → [reports](09-technology-and-reporting.md#reports) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, requested_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

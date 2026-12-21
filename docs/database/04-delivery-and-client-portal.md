# Delivery and client portal

[Database guide](README.md)

Status — Installed by the [Delivery](../../Modules/Delivery/database/migrations) (16 tables), [Portal](../../Modules/Portal/database/migrations) (2 tables: `portal_access`, `client_decisions`), and [Support](../../Modules/Support/database/migrations) (3 tables: `threads`, `messages`, `tickets`) modules.

[projects](04-delivery-and-client-portal.md#projects) · [project_members](04-delivery-and-client-portal.md#project_members) · [project_baselines](04-delivery-and-client-portal.md#project_baselines) · [project_forecasts](04-delivery-and-client-portal.md#project_forecasts) · [project_phases](04-delivery-and-client-portal.md#project_phases) · [control_domains](04-delivery-and-client-portal.md#control_domains) · [control_reviews](04-delivery-and-client-portal.md#control_reviews) · [sprints](04-delivery-and-client-portal.md#sprints) · [board_columns](04-delivery-and-client-portal.md#board_columns) · [tasks](04-delivery-and-client-portal.md#tasks) · [task_dependencies](04-delivery-and-client-portal.md#task_dependencies) · [time_entries](04-delivery-and-client-portal.md#time_entries) · [project_risks](04-delivery-and-client-portal.md#project_risks) · [change_requests](04-delivery-and-client-portal.md#change_requests) · [portal_access](04-delivery-and-client-portal.md#portal_access) · [deliverables](04-delivery-and-client-portal.md#deliverables) · [deliverable_versions](04-delivery-and-client-portal.md#deliverable_versions) · [client_decisions](04-delivery-and-client-portal.md#client_decisions) · [threads](04-delivery-and-client-portal.md#threads) · [messages](04-delivery-and-client-portal.md#messages) · [tickets](04-delivery-and-client-portal.md#tickets)

## projects

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `contract_id` | bigint | optional | — |
| `code` | character varying(40) | required | — |
| `name` | character varying(180) | required | — |
| `manager_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `currency` | character(3) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, account_id, id)`
- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id, contract_id` → [contracts](03-sales-and-relationships.md#contracts) `organization_id, account_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, contract_id` → [contracts](03-sales-and-relationships.md#contracts) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, manager_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [board_columns](04-delivery-and-client-portal.md#board_columns) · [change_requests](04-delivery-and-client-portal.md#change_requests) · [deliverables](04-delivery-and-client-portal.md#deliverables) · [documents](05-documents-and-communication.md#documents) · [initiatives](07-strategy-and-performance.md#initiatives) · [invoices](08-finance-and-operations.md#invoices) · [journal_lines](08-finance-and-operations.md#journal_lines) · [portal_access](04-delivery-and-client-portal.md#portal_access) · [project_baselines](04-delivery-and-client-portal.md#project_baselines) · [project_members](04-delivery-and-client-portal.md#project_members) · [project_phases](04-delivery-and-client-portal.md#project_phases) · [project_risks](04-delivery-and-client-portal.md#project_risks) · [purchase_orders](08-finance-and-operations.md#purchase_orders) · [sprints](04-delivery-and-client-portal.md#sprints) · [tasks](04-delivery-and-client-portal.md#tasks) · [threads](04-delivery-and-client-portal.md#threads) · [tickets](04-delivery-and-client-portal.md#tickets)

## project_members

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `role_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, member_id, role_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, role_id` → [roles](01-access-and-governance.md#roles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## project_baselines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `revision` | integer | required | — |
| `budget` | numeric(20,4) | required | — |
| `target_finish` | date | required | — |
| `quality_target` | numeric(7,4) | required | — |
| `approval_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, revision)`
- `PRIMARY KEY (id)`
- `CHECK (((quality_target >= (0)::numeric) AND (quality_target <= (100)::numeric)))`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [project_forecasts](04-delivery-and-client-portal.md#project_forecasts)

## project_forecasts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `baseline_id` | bigint | required | — |
| `measured_on` | date | required | — |
| `estimated_cost` | numeric(20,4) | required | — |
| `estimated_finish` | date | required | — |
| `quality_score` | numeric(7,4) | required | — |
| `explanation` | text | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, baseline_id, measured_on)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK (((quality_score >= (0)::numeric) AND (quality_score <= (100)::numeric)))`

### Foreign keys

- `organization_id, baseline_id` → [project_baselines](04-delivery-and-client-portal.md#project_baselines) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## project_phases

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `name` | character varying(96) | required | — |
| `position` | integer | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, id)`
- `UNIQUE (organization_id, project_id, "position")`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [control_reviews](04-delivery-and-client-portal.md#control_reviews) · [tasks](04-delivery-and-client-portal.md#tasks)

## control_domains

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(40) | required | — |
| `name` | character varying(120) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [control_reviews](04-delivery-and-client-portal.md#control_reviews)

## control_reviews

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `phase_id` | bigint | required | — |
| `domain_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `findings` | text | optional | — |
| `reviewed_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, phase_id, domain_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, domain_id` → [control_domains](04-delivery-and-client-portal.md#control_domains) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, phase_id` → [project_phases](04-delivery-and-client-portal.md#project_phases) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## sprints

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `number` | integer | required | — |
| `goal` | character varying(500) | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, id)`
- `UNIQUE (organization_id, project_id, number)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [tasks](04-delivery-and-client-portal.md#tasks)

## board_columns

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `name` | character varying(64) | required | — |
| `position` | integer | required | — |
| `wip_limit` | integer | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, id)`
- `UNIQUE (organization_id, project_id, "position")`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [tasks](04-delivery-and-client-portal.md#tasks)

## tasks

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `phase_id` | bigint | optional | — |
| `sprint_id` | bigint | optional | — |
| `column_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `title` | character varying(220) | required | — |
| `description` | text | optional | — |
| `assignee_id` | bigint | optional | — |
| `priority` | smallint | required | — |
| `points` | smallint | optional | — |
| `starts` | date | optional | — |
| `ends` | date | optional | — |
| `position` | integer | required | — |
| `done_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, assignee_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, column_id` → [board_columns](04-delivery-and-client-portal.md#board_columns) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, parent_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, phase_id` → [project_phases](04-delivery-and-client-portal.md#project_phases) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id, column_id` → [board_columns](04-delivery-and-client-portal.md#board_columns) `organization_id, project_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id, parent_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, project_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, project_id, phase_id` → [project_phases](04-delivery-and-client-portal.md#project_phases) `organization_id, project_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, project_id, sprint_id` → [sprints](04-delivery-and-client-portal.md#sprints) `organization_id, project_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, sprint_id` → [sprints](04-delivery-and-client-portal.md#sprints) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [external_tasks](09-technology-and-reporting.md#external_tasks) · [task_dependencies](04-delivery-and-client-portal.md#task_dependencies) · [tasks](04-delivery-and-client-portal.md#tasks) · [time_entries](04-delivery-and-client-portal.md#time_entries)

## task_dependencies

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `task_id` | bigint | required | — |
| `predecessor_id` | bigint | required | — |
| `lag_days` | integer | required | — |
| `dependency_type` | character(2) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((task_id <> predecessor_id))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, task_id, predecessor_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, predecessor_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, task_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## time_entries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `task_id` | bigint | required | — |
| `member_id` | bigint | required | — |
| `worked_on` | date | required | — |
| `minutes` | integer | required | — |
| `billable` | boolean | required | — |
| `approval_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((minutes >= 1) AND (minutes <= 1440)))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, task_id` → [tasks](04-delivery-and-client-portal.md#tasks) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## project_risks

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `description` | text | required | — |
| `likelihood` | smallint | required | — |
| `impact` | smallint | required | — |
| `response` | text | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((((impact >= 1) AND (impact <= 5)) AND ((likelihood >= 1) AND (likelihood <= 5))))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## change_requests

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `raised_by` | bigint | required | — |
| `details` | text | required | — |
| `cost_delta` | numeric(20,4) | required | — |
| `days_delta` | integer | required | — |
| `approval_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, raised_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## portal_access

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `contact_id` | bigint | required | — |
| `user_id` | bigint | required | — |
| `can_approve` | boolean | required | — |
| `expires_at` | timestamp with time zone | optional | — |
| `revoked_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, project_id, id)`
- `UNIQUE (organization_id, project_id, user_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, contact_id` → [contacts](03-sales-and-relationships.md#contacts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `user_id` → [users](00-starter.md#users) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [client_decisions](04-delivery-and-client-portal.md#client_decisions) · [media_events](10-shared-media-library.md#media_events) · [media_shares](10-shared-media-library.md#media_shares) · [media_uploads](10-shared-media-library.md#media_uploads) · [tickets](04-delivery-and-client-portal.md#tickets)

## deliverables

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `output_id` | bigint | optional | — |
| `title` | character varying(180) | required | — |
| `due_on` | date | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, output_id` → [offer_outputs](02-publishing-and-service-catalogue.md#offer_outputs) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [deliverable_versions](04-delivery-and-client-portal.md#deliverable_versions)

## deliverable_versions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `deliverable_id` | bigint | required | — |
| `revision` | integer | required | — |
| `file_id` | bigint | required | — |
| `published_by` | bigint | required | — |
| `published_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, deliverable_id, revision)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, deliverable_id` → [deliverables](04-delivery-and-client-portal.md#deliverables) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, file_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, published_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [client_decisions](04-delivery-and-client-portal.md#client_decisions)

## client_decisions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `version_id` | bigint | required | — |
| `access_id` | bigint | required | — |
| `decision` | character varying(24) | required | — |
| `comment` | text | optional | — |
| `decided_at` | timestamp with time zone | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, version_id, access_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, access_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, version_id` → [deliverable_versions](04-delivery-and-client-portal.md#deliverable_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## threads

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `subject` | character varying(180) | required | — |
| `visibility` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [messages](04-delivery-and-client-portal.md#messages)

## messages

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `thread_id` | bigint | required | — |
| `sender_id` | bigint | required | — |
| `body` | text | required | — |
| `sent_at` | timestamp with time zone | required | — |
| `attachment_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, attachment_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, thread_id` → [threads](04-delivery-and-client-portal.md#threads) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `sender_id` → [users](00-starter.md#users) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## tickets

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `project_id` | bigint | required | — |
| `access_id` | bigint | optional | — |
| `assigned_to` | bigint | optional | — |
| `subject` | character varying(200) | required | — |
| `details` | text | required | — |
| `priority` | smallint | required | — |
| `status` | character varying(24) | required | — |
| `respond_by` | timestamp with time zone | optional | — |
| `resolved_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, access_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, assigned_to` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id, access_id` → [portal_access](04-delivery-and-client-portal.md#portal_access) `organization_id, project_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

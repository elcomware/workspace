# Sales and relationships

[Database guide](README.md)

Status — Installed by the [Marketing](../../Modules/Marketing/database/migrations) (1 table: `campaigns`) and [Sales](../../Modules/Sales/database/migrations) (12 tables) modules.

[accounts](03-sales-and-relationships.md#accounts) · [contacts](03-sales-and-relationships.md#contacts) · [campaigns](03-sales-and-relationships.md#campaigns) · [enquiries](03-sales-and-relationships.md#enquiries) · [answers](03-sales-and-relationships.md#answers) · [pipelines](03-sales-and-relationships.md#pipelines) · [pipeline_stages](03-sales-and-relationships.md#pipeline_stages) · [opportunities](03-sales-and-relationships.md#opportunities) · [stage_history](03-sales-and-relationships.md#stage_history) · [follow_ups](03-sales-and-relationships.md#follow_ups) · [proposals](03-sales-and-relationships.md#proposals) · [proposal_lines](03-sales-and-relationships.md#proposal_lines) · [contracts](03-sales-and-relationships.md#contracts)

## accounts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(180) | required | — |
| `kind` | character varying(32) | required | — |
| `status` | character varying(32) | required | — |
| `website` | character varying(512) | optional | — |
| `country` | character(2) | optional | — |
| `owner_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [contacts](03-sales-and-relationships.md#contacts) · [contracts](03-sales-and-relationships.md#contracts) · [documents](05-documents-and-communication.md#documents) · [invoices](08-finance-and-operations.md#invoices) · [opportunities](03-sales-and-relationships.md#opportunities) · [payments](08-finance-and-operations.md#payments) · [projects](04-delivery-and-client-portal.md#projects) · [purchase_orders](08-finance-and-operations.md#purchase_orders)

## contacts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `name` | character varying(160) | required | — |
| `email` | character varying(254) | optional | — |
| `phone` | character varying(32) | optional | — |
| `job_title` | character varying(120) | optional | — |
| `consent_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, account_id, id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [enquiries](03-sales-and-relationships.md#enquiries) · [opportunities](03-sales-and-relationships.md#opportunities) · [portal_access](04-delivery-and-client-portal.md#portal_access)

## campaigns

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(180) | required | — |
| `channel` | character varying(32) | required | — |
| `owner_id` | bigint | required | — |
| `budget` | numeric(20,4) | required | — |
| `currency` | character(3) | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [enquiries](03-sales-and-relationships.md#enquiries)

## enquiries

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `site_id` | bigint | optional | — |
| `contact_id` | bigint | optional | — |
| `campaign_id` | bigint | optional | — |
| `sender` | character varying(160) | required | — |
| `email` | character varying(254) | required | — |
| `needs` | text | required | — |
| `received_at` | timestamp with time zone | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, campaign_id` → [campaigns](03-sales-and-relationships.md#campaigns) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, contact_id` → [contacts](03-sales-and-relationships.md#contacts) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, site_id` → [sites](02-publishing-and-service-catalogue.md#sites) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [answers](03-sales-and-relationships.md#answers) · [opportunities](03-sales-and-relationships.md#opportunities)

## answers

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `enquiry_id` | bigint | required | — |
| `question_id` | bigint | required | — |
| `response` | jsonb | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, enquiry_id, question_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, enquiry_id` → [enquiries](03-sales-and-relationships.md#enquiries) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, question_id` → [questions](02-publishing-and-service-catalogue.md#questions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## pipelines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(100) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, name)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [pipeline_stages](03-sales-and-relationships.md#pipeline_stages)

## pipeline_stages

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `pipeline_id` | bigint | required | — |
| `name` | character varying(80) | required | — |
| `position` | integer | required | — |
| `probability` | numeric(7,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, pipeline_id, "position")`
- `PRIMARY KEY (id)`
- `CHECK (((probability >= (0)::numeric) AND (probability <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, pipeline_id` → [pipelines](03-sales-and-relationships.md#pipelines) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [opportunities](03-sales-and-relationships.md#opportunities) · [stage_history](03-sales-and-relationships.md#stage_history)

## opportunities

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `contact_id` | bigint | optional | — |
| `enquiry_id` | bigint | optional | — |
| `stage_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `title` | character varying(180) | required | — |
| `needs` | text | required | — |
| `outputs` | text | required | — |
| `forecast` | numeric(20,4) | required | — |
| `currency` | character(3) | required | — |
| `expected_close` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, enquiry_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id, contact_id` → [contacts](03-sales-and-relationships.md#contacts) `organization_id, account_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, contact_id` → [contacts](03-sales-and-relationships.md#contacts) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, enquiry_id` → [enquiries](03-sales-and-relationships.md#enquiries) `organization_id, id` · 0..1 parent per row · 0..1 children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stage_id` → [pipeline_stages](03-sales-and-relationships.md#pipeline_stages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [follow_ups](03-sales-and-relationships.md#follow_ups) · [proposals](03-sales-and-relationships.md#proposals) · [stage_history](03-sales-and-relationships.md#stage_history)

## stage_history

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `opportunity_id` | bigint | required | — |
| `stage_id` | bigint | required | — |
| `changed_by` | bigint | required | — |
| `entered_at` | timestamp with time zone | required | — |
| `exited_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, changed_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, opportunity_id` → [opportunities](03-sales-and-relationships.md#opportunities) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stage_id` → [pipeline_stages](03-sales-and-relationships.md#pipeline_stages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## follow_ups

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `opportunity_id` | bigint | required | — |
| `assigned_to` | bigint | required | — |
| `due_at` | timestamp with time zone | required | — |
| `subject` | character varying(180) | required | — |
| `outcome` | text | optional | — |
| `completed_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, assigned_to` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, opportunity_id` → [opportunities](03-sales-and-relationships.md#opportunities) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## proposals

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `opportunity_id` | bigint | required | — |
| `reference` | character varying(48) | required | — |
| `revision` | integer | required | — |
| `currency` | character(3) | required | — |
| `status` | character varying(24) | required | — |
| `expires_on` | date | required | — |
| `terms` | text | required | — |
| `approval_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, reference, revision)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, opportunity_id` → [opportunities](03-sales-and-relationships.md#opportunities) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [contracts](03-sales-and-relationships.md#contracts) · [proposal_lines](03-sales-and-relationships.md#proposal_lines)

## proposal_lines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `proposal_id` | bigint | required | — |
| `offer_id` | bigint | optional | — |
| `description` | text | required | — |
| `quantity` | numeric(20,6) | required | — |
| `unit_price` | numeric(20,4) | required | — |
| `tax_rate` | numeric(7,4) | required | — |
| `position` | integer | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, proposal_id, "position")`
- `PRIMARY KEY (id)`
- `CHECK ((quantity > (0)::numeric))`
- `CHECK (((tax_rate >= (0)::numeric) AND (tax_rate <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, offer_id` → [offers](02-publishing-and-service-catalogue.md#offers) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, proposal_id` → [proposals](03-sales-and-relationships.md#proposals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## contracts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `account_id` | bigint | required | — |
| `proposal_id` | bigint | optional | — |
| `reference` | character varying(60) | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `signed_at` | timestamp with time zone | optional | — |
| `agreement_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, account_id, id)`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, proposal_id)`
- `UNIQUE (organization_id, reference)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, account_id` → [accounts](03-sales-and-relationships.md#accounts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, agreement_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, proposal_id` → [proposals](03-sales-and-relationships.md#proposals) `organization_id, id` · 0..1 parent per row · 0..1 children per parent · delete RESTRICT

**Referenced by** [projects](04-delivery-and-client-portal.md#projects)

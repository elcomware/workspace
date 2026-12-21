# Strategy and performance

[Database guide](README.md)

Status — Installed by the [Strategy](../../Modules/Strategy/database/migrations) (10 tables) and [Performance](../../Modules/Performance/database/migrations) (8 tables) modules.

[strategic_plans](07-strategy-and-performance.md#strategic_plans) · [annual_plans](07-strategy-and-performance.md#annual_plans) · [objectives](07-strategy-and-performance.md#objectives) · [indicators](07-strategy-and-performance.md#indicators) · [measurements](07-strategy-and-performance.md#measurements) · [stakeholders](07-strategy-and-performance.md#stakeholders) · [stakeholder_interests](07-strategy-and-performance.md#stakeholder_interests) · [initiatives](07-strategy-and-performance.md#initiatives) · [offer_strategies](07-strategy-and-performance.md#offer_strategies) · [offer_results](07-strategy-and-performance.md#offer_results) · [review_cycles](07-strategy-and-performance.md#review_cycles) · [rating_bands](07-strategy-and-performance.md#rating_bands) · [appraisals](07-strategy-and-performance.md#appraisals) · [employee_goals](07-strategy-and-performance.md#employee_goals) · [goal_evidence](07-strategy-and-performance.md#goal_evidence) · [evaluations](07-strategy-and-performance.md#evaluations) · [goal_scores](07-strategy-and-performance.md#goal_scores) · [review_decisions](07-strategy-and-performance.md#review_decisions)

## strategic_plans

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(180) | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `purpose` | text | required | — |
| `status` | character varying(24) | required | — |
| `owner_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [annual_plans](07-strategy-and-performance.md#annual_plans) · [offer_strategies](07-strategy-and-performance.md#offer_strategies)

## annual_plans

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `plan_id` | bigint | required | — |
| `year` | smallint | required | — |
| `unit_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, plan_id, year, unit_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, plan_id` → [strategic_plans](07-strategy-and-performance.md#strategic_plans) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [objectives](07-strategy-and-performance.md#objectives) · [review_cycles](07-strategy-and-performance.md#review_cycles)

## objectives

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `annual_plan_id` | bigint | required | — |
| `parent_id` | bigint | optional | — |
| `pillar` | character varying(24) | required | — |
| `title` | character varying(200) | required | — |
| `owner_id` | bigint | required | — |
| `weight` | numeric(7,4) | required | — |
| `due_on` | date | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((parent_id <> id))`
- `UNIQUE (organization_id, id)`
- `CHECK (((pillar)::text = ANY ((ARRAY['people'::character varying, 'process'::character varying, 'purpose'::character varying])::text[])))`
- `PRIMARY KEY (id)`
- `CHECK (((weight >= (0)::numeric) AND (weight <= (100)::numeric)))`

### Foreign keys

- `organization_id, annual_plan_id` → [annual_plans](07-strategy-and-performance.md#annual_plans) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, parent_id` → [objectives](07-strategy-and-performance.md#objectives) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [indicators](07-strategy-and-performance.md#indicators) · [initiatives](07-strategy-and-performance.md#initiatives) · [objectives](07-strategy-and-performance.md#objectives)

## indicators

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `objective_id` | bigint | required | — |
| `name` | character varying(180) | required | — |
| `unit` | character varying(48) | required | — |
| `baseline` | numeric(20,6) | required | — |
| `target` | numeric(20,6) | required | — |
| `direction` | character varying(16) | required | — |
| `cadence` | character varying(24) | required | — |
| `formula` | character varying(500) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((direction)::text = ANY ((ARRAY['increase'::character varying, 'decrease'::character varying, 'maintain'::character varying])::text[])))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, objective_id` → [objectives](07-strategy-and-performance.md#objectives) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employee_goals](07-strategy-and-performance.md#employee_goals) · [measurements](07-strategy-and-performance.md#measurements) · [stakeholder_interests](07-strategy-and-performance.md#stakeholder_interests)

## measurements

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `indicator_id` | bigint | required | — |
| `period_end` | date | required | — |
| `actual` | numeric(20,6) | required | — |
| `recorded_by` | bigint | required | — |
| `recorded_at` | timestamp with time zone | required | — |
| `evidence_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, indicator_id, period_end)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, evidence_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, indicator_id` → [indicators](07-strategy-and-performance.md#indicators) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, recorded_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## stakeholders

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(160) | required | — |
| `kind` | character varying(48) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, name)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [stakeholder_interests](07-strategy-and-performance.md#stakeholder_interests)

## stakeholder_interests

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `stakeholder_id` | bigint | required | — |
| `indicator_id` | bigint | required | — |
| `interest` | text | required | — |
| `weight` | numeric(7,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, stakeholder_id, indicator_id)`
- `PRIMARY KEY (id)`
- `CHECK (((weight >= (0)::numeric) AND (weight <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, indicator_id` → [indicators](07-strategy-and-performance.md#indicators) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stakeholder_id` → [stakeholders](07-strategy-and-performance.md#stakeholders) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## initiatives

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `objective_id` | bigint | required | — |
| `project_id` | bigint | optional | — |
| `title` | character varying(180) | required | — |
| `owner_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, objective_id` → [objectives](07-strategy-and-performance.md#objectives) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, project_id` → [projects](04-delivery-and-client-portal.md#projects) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## offer_strategies

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `plan_id` | bigint | required | — |
| `offer_id` | bigint | required | — |
| `positioning` | character varying(48) | required | — |
| `rationale` | text | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, plan_id, offer_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, offer_id` → [offers](02-publishing-and-service-catalogue.md#offers) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, plan_id` → [strategic_plans](07-strategy-and-performance.md#strategic_plans) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [offer_results](07-strategy-and-performance.md#offer_results)

## offer_results

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `strategy_id` | bigint | required | — |
| `period_end` | date | required | — |
| `sales` | numeric(20,4) | required | — |
| `cost` | numeric(20,4) | required | — |
| `currency` | character(3) | required | — |
| `quality` | numeric(7,4) | required | — |
| `satisfaction` | numeric(7,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, strategy_id, period_end, currency)`
- `PRIMARY KEY (id)`
- `CHECK (((quality >= (0)::numeric) AND (quality <= (100)::numeric)))`
- `CHECK (((satisfaction >= (0)::numeric) AND (satisfaction <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, strategy_id` → [offer_strategies](07-strategy-and-performance.md#offer_strategies) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## review_cycles

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(120) | required | — |
| `annual_plan_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, annual_plan_id` → [annual_plans](07-strategy-and-performance.md#annual_plans) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [appraisals](07-strategy-and-performance.md#appraisals) · [rating_bands](07-strategy-and-performance.md#rating_bands)

## rating_bands

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `cycle_id` | bigint | required | — |
| `label` | character varying(80) | required | — |
| `minimum` | numeric(20,6) | required | — |
| `maximum` | numeric(20,6) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((maximum >= minimum))`
- `UNIQUE (organization_id, cycle_id, id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, cycle_id` → [review_cycles](07-strategy-and-performance.md#review_cycles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [appraisals](07-strategy-and-performance.md#appraisals)

## appraisals

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `cycle_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `manager_id` | bigint | required | — |
| `status` | character varying(24) | required | — |
| `final_score` | numeric(20,6) | optional | — |
| `band_id` | bigint | optional | — |
| `approval_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, cycle_id, employee_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, band_id` → [rating_bands](07-strategy-and-performance.md#rating_bands) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, cycle_id, band_id` → [rating_bands](07-strategy-and-performance.md#rating_bands) `organization_id, cycle_id, id` · 0..1 parent per row · 0..many children per parent · delete NO ACTION
- `organization_id, cycle_id` → [review_cycles](07-strategy-and-performance.md#review_cycles) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, manager_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employee_goals](07-strategy-and-performance.md#employee_goals) · [evaluations](07-strategy-and-performance.md#evaluations) · [review_decisions](07-strategy-and-performance.md#review_decisions)

## employee_goals

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `appraisal_id` | bigint | required | — |
| `indicator_id` | bigint | required | — |
| `title` | character varying(200) | required | — |
| `target` | numeric(20,6) | required | — |
| `actual` | numeric(20,6) | optional | — |
| `weight` | numeric(7,4) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK (((weight >= (0)::numeric) AND (weight <= (100)::numeric)))`

### Foreign keys

- `organization_id, appraisal_id` → [appraisals](07-strategy-and-performance.md#appraisals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, indicator_id` → [indicators](07-strategy-and-performance.md#indicators) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [goal_evidence](07-strategy-and-performance.md#goal_evidence) · [goal_scores](07-strategy-and-performance.md#goal_scores)

## goal_evidence

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `goal_id` | bigint | required | — |
| `file_id` | bigint | required | — |
| `submitted_by` | bigint | required | — |
| `comment` | text | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, file_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, goal_id` → [employee_goals](07-strategy-and-performance.md#employee_goals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, submitted_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## evaluations

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `appraisal_id` | bigint | required | — |
| `reviewer_id` | bigint | required | — |
| `perspective` | character varying(24) | required | — |
| `weight` | numeric(7,4) | required | — |
| `submitted_at` | timestamp with time zone | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, appraisal_id, reviewer_id, perspective)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK (((weight >= (0)::numeric) AND (weight <= (100)::numeric)))`

### Foreign keys

- `organization_id, appraisal_id` → [appraisals](07-strategy-and-performance.md#appraisals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, reviewer_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [goal_scores](07-strategy-and-performance.md#goal_scores)

## goal_scores

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `evaluation_id` | bigint | required | — |
| `goal_id` | bigint | required | — |
| `score` | numeric(20,6) | required | — |
| `feedback` | text | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, evaluation_id, goal_id)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, evaluation_id` → [evaluations](07-strategy-and-performance.md#evaluations) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, goal_id` → [employee_goals](07-strategy-and-performance.md#employee_goals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## review_decisions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `appraisal_id` | bigint | required | — |
| `decided_by` | bigint | required | — |
| `previous_score` | numeric(20,6) | optional | — |
| `new_score` | numeric(20,6) | required | — |
| `reason` | text | required | — |
| `evidence_id` | bigint | optional | — |
| `bonus` | numeric(20,4) | optional | — |
| `currency` | character(3) | optional | — |
| `development_plan` | text | optional | — |
| `letter_id` | bigint | optional | — |
| `decided_at` | timestamp with time zone | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK (((bonus IS NULL) = (currency IS NULL)))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, appraisal_id` → [appraisals](07-strategy-and-performance.md#appraisals) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, decided_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, evidence_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, letter_id` → [document_versions](05-documents-and-communication.md#document_versions) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

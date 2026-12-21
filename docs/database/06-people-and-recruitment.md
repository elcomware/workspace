# People and recruitment

[Database guide](README.md)

Status — Installed by the [People](../../Modules/People/database/migrations) (16 tables) and [Payroll](../../Modules/Payroll/database/migrations) (6 tables) modules.

[positions](06-people-and-recruitment.md#positions) · [vacancies](06-people-and-recruitment.md#vacancies) · [hiring_stages](06-people-and-recruitment.md#hiring_stages) · [candidates](06-people-and-recruitment.md#candidates) · [applications](06-people-and-recruitment.md#applications) · [interviews](06-people-and-recruitment.md#interviews) · [criteria](06-people-and-recruitment.md#criteria) · [interview_scores](06-people-and-recruitment.md#interview_scores) · [job_offers](06-people-and-recruitment.md#job_offers) · [employees](06-people-and-recruitment.md#employees) · [employment_contracts](06-people-and-recruitment.md#employment_contracts) · [onboarding_plans](06-people-and-recruitment.md#onboarding_plans) · [onboarding_tasks](06-people-and-recruitment.md#onboarding_tasks) · [leave_types](06-people-and-recruitment.md#leave_types) · [leave_balances](06-people-and-recruitment.md#leave_balances) · [leave_requests](06-people-and-recruitment.md#leave_requests) · [pay_components](06-people-and-recruitment.md#pay_components) · [pay_rules](06-people-and-recruitment.md#pay_rules) · [employee_benefits](06-people-and-recruitment.md#employee_benefits) · [pay_runs](06-people-and-recruitment.md#pay_runs) · [payslips](06-people-and-recruitment.md#payslips) · [payslip_lines](06-people-and-recruitment.md#payslip_lines)

## positions

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `unit_id` | bigint | required | — |
| `title` | character varying(120) | required | — |
| `grade` | character varying(40) | required | — |
| `reports_to_id` | bigint | optional | — |
| `description` | text | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((reports_to_id <> id))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, reports_to_id` → [positions](06-people-and-recruitment.md#positions) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, unit_id` → [units](01-access-and-governance.md#units) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employment_contracts](06-people-and-recruitment.md#employment_contracts) · [positions](06-people-and-recruitment.md#positions) · [vacancies](06-people-and-recruitment.md#vacancies)

## vacancies

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `position_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `opens_at` | timestamp with time zone | required | — |
| `closes_at` | timestamp with time zone | optional | — |
| `status` | character varying(24) | required | — |
| `publication_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, position_id` → [positions](06-people-and-recruitment.md#positions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, publication_id` → [page_versions](02-publishing-and-service-catalogue.md#page_versions) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [applications](06-people-and-recruitment.md#applications) · [hiring_stages](06-people-and-recruitment.md#hiring_stages)

## hiring_stages

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `vacancy_id` | bigint | required | — |
| `name` | character varying(96) | required | — |
| `position` | integer | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, vacancy_id, id)`
- `UNIQUE (organization_id, vacancy_id, "position")`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, vacancy_id` → [vacancies](06-people-and-recruitment.md#vacancies) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [applications](06-people-and-recruitment.md#applications) · [criteria](06-people-and-recruitment.md#criteria) · [interviews](06-people-and-recruitment.md#interviews)

## candidates

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `full_name` | character varying(160) | required | — |
| `email` | character varying(254) | required | — |
| `phone` | character varying(32) | optional | — |
| `consent_at` | timestamp with time zone | optional | — |
| `retain_until` | date | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [applications](06-people-and-recruitment.md#applications)

## applications

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `vacancy_id` | bigint | required | — |
| `candidate_id` | bigint | required | — |
| `stage_id` | bigint | required | — |
| `cv_id` | bigint | optional | — |
| `applied_at` | timestamp with time zone | required | — |
| `outcome` | character varying(32) | optional | — |
| `decision_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, vacancy_id, candidate_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, candidate_id` → [candidates](06-people-and-recruitment.md#candidates) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, cv_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, decision_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stage_id` → [hiring_stages](06-people-and-recruitment.md#hiring_stages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, vacancy_id` → [vacancies](06-people-and-recruitment.md#vacancies) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, vacancy_id, stage_id` → [hiring_stages](06-people-and-recruitment.md#hiring_stages) `organization_id, vacancy_id, id` · 1 parent per row · 0..many children per parent · delete NO ACTION

**Referenced by** [interviews](06-people-and-recruitment.md#interviews) · [job_offers](06-people-and-recruitment.md#job_offers)

## interviews

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `application_id` | bigint | required | — |
| `stage_id` | bigint | required | — |
| `scheduled_at` | timestamp with time zone | required | — |
| `status` | character varying(24) | required | — |
| `notes` | text | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, application_id` → [applications](06-people-and-recruitment.md#applications) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stage_id` → [hiring_stages](06-people-and-recruitment.md#hiring_stages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [interview_scores](06-people-and-recruitment.md#interview_scores)

## criteria

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `stage_id` | bigint | required | — |
| `name` | character varying(160) | required | — |
| `weight` | numeric(7,4) | required | — |
| `max_score` | numeric(20,6) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`
- `CHECK (((weight >= (0)::numeric) AND (weight <= (100)::numeric)))`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, stage_id` → [hiring_stages](06-people-and-recruitment.md#hiring_stages) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [interview_scores](06-people-and-recruitment.md#interview_scores)

## interview_scores

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `interview_id` | bigint | required | — |
| `criterion_id` | bigint | required | — |
| `reviewer_id` | bigint | required | — |
| `score` | numeric(20,6) | required | — |
| `notes` | text | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, interview_id, criterion_id, reviewer_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, criterion_id` → [criteria](06-people-and-recruitment.md#criteria) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, interview_id` → [interviews](06-people-and-recruitment.md#interviews) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, reviewer_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## job_offers

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `application_id` | bigint | required | — |
| `letter_id` | bigint | required | — |
| `issued_at` | timestamp with time zone | required | — |
| `expires_on` | date | required | — |
| `accepted_at` | timestamp with time zone | optional | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, application_id` → [applications](06-people-and-recruitment.md#applications) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, letter_id` → [document_versions](05-documents-and-communication.md#document_versions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employees](06-people-and-recruitment.md#employees)

## employees

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `member_id` | bigint | optional | — |
| `hire_offer_id` | bigint | optional | — |
| `staff_no` | character varying(48) | required | — |
| `legal_name` | character varying(160) | required | — |
| `manager_id` | bigint | optional | — |
| `location_id` | bigint | required | — |
| `hired_on` | date | required | — |
| `left_on` | date | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((manager_id <> id))`
- `UNIQUE (organization_id, hire_offer_id)`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, member_id)`
- `UNIQUE (organization_id, staff_no)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, hire_offer_id` → [job_offers](06-people-and-recruitment.md#job_offers) `organization_id, id` · 0..1 parent per row · 0..1 children per parent · delete RESTRICT
- `organization_id, location_id` → [locations](01-access-and-governance.md#locations) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, manager_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, member_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 0..1 parent per row · 0..1 children per parent · delete RESTRICT

**Referenced by** [appraisals](07-strategy-and-performance.md#appraisals) · [employee_benefits](06-people-and-recruitment.md#employee_benefits) · [employees](06-people-and-recruitment.md#employees) · [employment_contracts](06-people-and-recruitment.md#employment_contracts) · [evaluations](07-strategy-and-performance.md#evaluations) · [fixed_assets](08-finance-and-operations.md#fixed_assets) · [leave_balances](06-people-and-recruitment.md#leave_balances) · [leave_requests](06-people-and-recruitment.md#leave_requests) · [onboarding_plans](06-people-and-recruitment.md#onboarding_plans)

## employment_contracts

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `position_id` | bigint | required | — |
| `category` | character varying(40) | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `base_pay` | numeric(20,4) | required | — |
| `frequency` | character varying(24) | required | — |
| `currency` | character(3) | required | — |
| `signed_copy_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, position_id` → [positions](06-people-and-recruitment.md#positions) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, signed_copy_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [payslips](06-people-and-recruitment.md#payslips)

## onboarding_plans

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `status` | character varying(24) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [onboarding_tasks](06-people-and-recruitment.md#onboarding_tasks)

## onboarding_tasks

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `plan_id` | bigint | required | — |
| `owner_id` | bigint | required | — |
| `title` | character varying(180) | required | — |
| `due_on` | date | required | — |
| `completed_at` | timestamp with time zone | optional | — |
| `evidence_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, evidence_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, owner_id` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, plan_id` → [onboarding_plans](06-people-and-recruitment.md#onboarding_plans) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## leave_types

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `name` | character varying(80) | required | — |
| `paid` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, name)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [leave_balances](06-people-and-recruitment.md#leave_balances) · [leave_requests](06-people-and-recruitment.md#leave_requests)

## leave_balances

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `leave_type_id` | bigint | required | — |
| `year` | smallint | required | — |
| `granted` | numeric(20,6) | required | — |
| `carried` | numeric(20,6) | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, employee_id, leave_type_id, year)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, leave_type_id` → [leave_types](06-people-and-recruitment.md#leave_types) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## leave_requests

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `leave_type_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `days` | numeric(20,6) | required | — |
| `approval_id` | bigint | required | — |
| `letter_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, leave_type_id` → [leave_types](06-people-and-recruitment.md#leave_types) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, letter_id` → [document_versions](05-documents-and-communication.md#document_versions) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

## pay_components

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `code` | character varying(40) | required | — |
| `label` | character varying(140) | required | — |
| `category` | character varying(32) | required | — |
| `payer` | character varying(24) | required | — |
| `taxable` | boolean | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, code)`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [employee_benefits](06-people-and-recruitment.md#employee_benefits) · [pay_rules](06-people-and-recruitment.md#pay_rules) · [payslip_lines](06-people-and-recruitment.md#payslip_lines)

## pay_rules

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `component_id` | bigint | required | — |
| `jurisdiction` | character varying(32) | required | — |
| `starts` | date | required | — |
| `ends` | date | optional | — |
| `expression` | jsonb | required | — |
| `approved_by` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approved_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, component_id` → [pay_components](06-people-and-recruitment.md#pay_components) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [payslip_lines](06-people-and-recruitment.md#payslip_lines)

## employee_benefits

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `employee_id` | bigint | required | — |
| `component_id` | bigint | required | — |
| `amount` | numeric(20,4) | required | — |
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

- `organization_id, component_id` → [pay_components](06-people-and-recruitment.md#pay_components) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, employee_id` → [employees](06-people-and-recruitment.md#employees) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT

## pay_runs

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `starts` | date | required | — |
| `ends` | date | required | — |
| `currency` | character(3) | required | — |
| `status` | character varying(24) | required | — |
| `prepared_by` | bigint | required | — |
| `approval_id` | bigint | required | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((ends >= starts))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, starts, ends, currency)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, approval_id` → [approval_requests](01-access-and-governance.md#approval_requests) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, prepared_by` → [memberships](00-starter.md#memberships) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [payslips](06-people-and-recruitment.md#payslips) · [vouchers](08-finance-and-operations.md#vouchers)

## payslips

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `run_id` | bigint | required | — |
| `contract_id` | bigint | required | — |
| `gross` | numeric(20,4) | required | — |
| `deductions` | numeric(20,4) | required | — |
| `net` | numeric(20,4) | required | — |
| `pdf_id` | bigint | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `CHECK ((net = (gross - deductions)))`
- `UNIQUE (organization_id, id)`
- `UNIQUE (organization_id, run_id, contract_id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, contract_id` → [employment_contracts](06-people-and-recruitment.md#employment_contracts) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, pdf_id` → [assets](01-access-and-governance.md#assets) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, run_id` → [pay_runs](06-people-and-recruitment.md#pay_runs) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT

**Referenced by** [payslip_lines](06-people-and-recruitment.md#payslip_lines)

## payslip_lines

| Field | PostgreSQL type and limit | Presence | Default |
|---|---|---|---|
| `id` | bigint | required | `identity` |
| `organization_id` | bigint | required | — |
| `payslip_id` | bigint | required | — |
| `component_id` | bigint | required | — |
| `rule_id` | bigint | optional | — |
| `amount` | numeric(20,4) | required | — |
| `base` | numeric(20,4) | optional | — |
| `rate` | numeric(20,6) | optional | — |
| `created_at` | timestamp with time zone | required | `now()` |
| `updated_at` | timestamp with time zone | required | `now()` |

### Keys and checks

- `UNIQUE (organization_id, id)`
- `PRIMARY KEY (id)`

### Foreign keys

- `organization_id, component_id` → [pay_components](06-people-and-recruitment.md#pay_components) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id` → [organizations](00-starter.md#organizations) `id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, payslip_id` → [payslips](06-people-and-recruitment.md#payslips) `organization_id, id` · 1 parent per row · 0..many children per parent · delete RESTRICT
- `organization_id, rule_id` → [pay_rules](06-people-and-recruitment.md#pay_rules) `organization_id, id` · 0..1 parent per row · 0..many children per parent · delete RESTRICT

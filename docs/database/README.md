# Elcomware Workspace database guide

This is the review baseline for a Laravel modular monolith. All 19 `nwidart/laravel-modules` modules and core migrations install the full schema: [core migrations](../../database/migrations) (12 tables), [Access](../../Modules/Access/database/migrations) (13), [Publishing](../../Modules/Publishing/database/migrations) (12), [Catalogue](../../Modules/Catalogue/database/migrations) (4), [Marketing](../../Modules/Marketing/database/migrations) (1), [Sales](../../Modules/Sales/database/migrations) (12), [Delivery](../../Modules/Delivery/database/migrations) (16), [Portal](../../Modules/Portal/database/migrations) (2), [Support](../../Modules/Support/database/migrations) (3), [Documents](../../Modules/Documents/database/migrations) (4), [Communications](../../Modules/Communications/database/migrations) (2), [People](../../Modules/People/database/migrations) (16), [Payroll](../../Modules/Payroll/database/migrations) (6), [Strategy](../../Modules/Strategy/database/migrations) (10), [Performance](../../Modules/Performance/database/migrations) (8), [Operations](../../Modules/Operations/database/migrations) (2), [Finance](../../Modules/Finance/database/migrations) (13), [Integrations](../../Modules/Integrations/database/migrations) (4), [Reporting](../../Modules/Reporting/database/migrations) (2), and [Media](../../Modules/Media/database/migrations) (23 tables including `assets`, plus the `media_usage` view). That makes **165 application tables** (plus the `media_usage` view) excluding Laravel’s migration ledger. **0 candidate tables** remain in [proposed.sql](proposed.sql).

| Module | Tables | Fields | Foreign keys |
|---|---:|---:|---:|
| [Starter](00-starter.md) | 12 | 78 | 4 |
| [Access and governance](01-access-and-governance.md) | 14 | 123 | 36 |
| [Publishing and service catalogue](02-publishing-and-service-catalogue.md) | 16 | 150 | 47 |
| [Sales and relationships](03-sales-and-relationships.md) | 13 | 131 | 40 |
| [Delivery and client portal](04-delivery-and-client-portal.md) | 21 | 206 | 75 |
| [Documents and communication](05-documents-and-communication.md) | 6 | 61 | 20 |
| [People and recruitment](06-people-and-recruitment.md) | 22 | 211 | 72 |
| [Strategy and performance](07-strategy-and-performance.md) | 18 | 171 | 58 |
| [Finance and operations](08-finance-and-operations.md) | 15 | 151 | 50 |
| [Technology and reporting](09-technology-and-reporting.md) | 6 | 58 | 14 |
| [Shared media library](10-shared-media-library.md) | 22 | 252 | 97 |
| **Total** | **165** | **1,592** | **513** |

### Read or import

The eleven chapters list every column, length or precision, default, nullability, primary key, unique key, check, and incoming and outgoing relationship. Use [columns.csv](columns.csv), [relationships.csv](relationships.csv), [constraints.csv](constraints.csv) and [indexes.csv](indexes.csv) for filtering. These exports reflect a PostgreSQL 18.7 catalogue. Composite foreign keys count once per constraint. A simple and a composite constraint may guard the same link at different scopes.

### Media management

Read the [shared media plan](../Media.md) alongside the [22 media tables](10-shared-media-library.md) and the shared assets table. The media_usage view is additional to the table count. It resolves current direct business file pointers and polymorphic attachments.

### Suggested first implementation

Create an organisation, invite its initial members, grant permissions, then accept a website enquiry and convert it without retyping the brief. Keep accounts, contacts and users separate. An institutional client can have several contacts and portal users. A staff account can work in several organisations. A public registration alone never creates an employee or grants organisation access.

~~~mermaid
erDiagram
  users ||--o{ memberships : joins
  organizations ||--o{ memberships : contains
  memberships ||--o{ role_assignments : receives
  roles ||--o{ role_assignments : grants
  roles ||--o{ role_permissions : bundles
  permissions ||--o{ role_permissions : defines
  memberships ||--o{ accounts : owns
~~~

~~~mermaid
erDiagram
  accounts ||--o{ contacts : represents
  accounts ||--o{ opportunities : requests
  enquiries o|--o| opportunities : converts
  opportunities ||--o{ proposals : prices
  proposals o|--o| contracts : signs
  contracts o|--o{ projects : funds
  projects ||--o{ portal_access : authorizes
  projects ||--o{ deliverables : produces
  deliverables ||--o{ deliverable_versions : revises
  deliverable_versions ||--o{ client_decisions : receives
  portal_access ||--o{ client_decisions : records
~~~

### Storage and access decisions

- Use snake_case plural tables, bigint IDs and explicit foreign keys. The authenticated user is global. Membership is the identity for an action inside an organisation. A personal note belongs only to its author. The application never accepts an owner from the submitted note.
- Resolve organization_id from the current validated membership. Every scoped foreign key includes organization_id to reject accidental cross-organisation links. This does not filter reads. Require scoped queries, policies and negative tests for every module. Consider PostgreSQL row-level security before hosting unrelated tenants.
- A role assignment without a unit is organisation-wide. For each request verify membership status, grant dates, unit scope and permission. Invitations store only token hashes. Control self-approval in service policies. A grant to a portal contact applies only to its project and the permitted version. Recheck expiry, revocation and can_approve at decision time.
- The starter uses Laravel's standard global sessions and password reset tokens. sessions.user_id is indexed without a foreign key and can represent a guest. Reset email is a logical lookup. Audit entity and record_id, outbox payload and approval subject are descriptive fields, not enforced polymorphic relations. Bind approvals via the explicit request keys on each business record.
- Timestamp fields use UTC. Store the preferred IANA zone separately. Laravel framework timestamps may be nullable and timezone-naive. Business instants use timestamptz, calendar dates use date. Set updated_at on writes. Check intervals and prevent overlapping contracts, active pricing windows and cycles in the service transaction.
- varchar(n) limits characters, not bytes. PostgreSQL integer types are signed. Numeric(20,4) holds 16 integer digits and four fractional digits. Keep decimal arithmetic end to end. Round posted currency to its accounting precision. A stored rate in numeric(7,4) is a percentage between 0 and 100. KPI targets and actuals use numeric(20,6) so that outperformance can exceed 100. Currency codes have three characters. Validate ISO codes and BCP 47 tags in application code.
- text and jsonb have no business cap in these declarations. Apply limits per endpoint. The starter accepts up to 40,000 encoded bytes per note and 100 top-level blocks. Avatar uploads must be JPEG, PNG or WebP, at most 2 MiB and 4096 pixels per dimension. Keep object keys private. The future assets registry should include quarantine, retention and short-lived authorized downloads.
- Use parent-first migrations. Business foreign keys normally restrict deletion. Disable access, archive or anonymise according to retention policy. Cascade only dependent credentials and private drafts where explicitly declared. Enforce cycle detection for nested units, menus, subgoals, managers and tasks before saving.

### Domain rules still to implement

**Publishing.** Each localized path belongs to one site, locale and page. Review drafts before switching the single published revision in a transaction. Resolve fallback locales without loops. A content block owns display options, including full-width video and reduced-motion poster options. Keep price details on individual offers. Allow each service group to be purchased independently.

**Customer conversion.** Lock the enquiry, match the institutional account and contact, then create one opportunity. Record the previous and new stage in the same transaction. Freeze the accepted proposal revision, currency, tax and deliverables. Reuse its contract reference for one or more projects. Preserve the enquiry as source evidence.

**Delivery.** Project baselines preserve approved cost, completion date and target quality. Compare forecasts to their selected revision. Measure cost variance as estimated cost minus budget, finish variance as forecast date minus baseline date, and quality variance in points. A scenario changing duration needs an explicit capacity or rate assumption. The phase by domain matrix uses control_reviews. Prevent dependency cycles and check project access for every linked artifact.

**Recruitment and people.** Keep application stages specific to each vacancy. Record panel scores independently. Validate reviewer eligibility, score ranges and weights. A human decision authorizes the offer and later conversion. An accepted offer can create one employee. Separate the accountable onboarding owner from individual task owners. Prevent circular reporting lines. Limit access to hiring evidence, payroll and reviews by role.

~~~mermaid
erDiagram
  vacancies ||--o{ applications : attracts
  candidates ||--o{ applications : submits
  applications ||--o{ interviews : schedules
  interviews ||--o{ interview_scores : collects
  applications ||--o{ job_offers : considers
  job_offers o|--o| employees : hires
  employees ||--o{ onboarding_plans : starts
  employees ||--o{ employment_contracts : signs
  employment_contracts ||--o{ payslips : pays
  pay_runs ||--o{ payslips : groups
~~~

**Strategy and appraisal.** Break a multi-year plan into years and units. Combine People, Process and Purpose. Track shareholder returns alongside customer outcomes, employee welfare, regulatory obligations and ecology under Purpose. Use stakeholder interests to associate measures with each beneficiary. Show the signed gap, unit and period. Handle lower-is-better, equal-to-target, missing values and zero baselines explicitly. Use weighted self, manager and peer reviews with evidence. Verify weights total 100 per group. Store score overrides with the previous value, reviewer, reason and decision letter. Record quality differentiation per offer and measure cost, quality, margin and satisfaction separately.

**Finance.** Derive the trial balance, income statement, cash flow, balance sheet, liquidity and project returns from posted entries and dated source documents. A journal line has exactly one positive side. Posting requires a locked open period, at least two lines and equal debit and credit totals in the same currency. Enforce those cross-row rules in the future posting service and deferred constraints. Reverse posted entries through linked corrections. Disallow over-allocation, mixed currencies and mismatched payer accounts. Track employer contributions separately from employee deductions. Validate local tax and insurance rules before use. No rates or jurisdictional assumptions are hard-coded.

**Integrations.** Place outbound events in an outbox in the originating transaction. Deduplicate provider deliveries. Encrypt provider credentials outside the database and store references. Apply bounded retries and quarantine persistent failures. Use a server-side whitelist for report sources, formulas and pay rules. Never execute user-provided SQL or code.

### Validation

Use the CI job against a disposable PostgreSQL 18 database. Run Laravel migrations first. Then run the following from the repository root with a disposable database selected via PGDATABASE, PGUSER and PGHOST.

~~~sh
psql -v ON_ERROR_STOP=1 -f docs/database/proposed.sql -f docs/database/checks.sql
~~~

The proposed schema commits its DDL. The checks roll back their own test rows. Recreate the disposable database before rerunning. Only check in reviewed migrations as each domain is implemented.

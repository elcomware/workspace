# T14 · Default list filter and sort indexes

## What I did

Added seven targeted, additive PostgreSQL-compatible B-tree indexes for the directly filtered and ordered list branches. Existing default task and project ID ordering already has suitable tenant-scoped unique indexes; retained them. The new indexes cover the actual register kind/updated order, portfolio stage/id, project-task owner and sprint/id, support creation and update orders, and enquiry status/received order.

| Table            | Index columns                                |
| ---------------- | -------------------------------------------- |
| delivery_records | project_id, kind, updated_at, id             |
| projects         | organization_id, stage, id                   |
| tasks            | organization_id, project_id, assignee_id, id |
| tasks            | organization_id, project_id, sprint_id, id   |
| tickets          | organization_id, created_at, id              |
| tickets          | organization_id, updated_at                  |
| enquiries        | organization_id, status, received_at, id     |

## Checks

Red: expected register index was missing. Green: seven index definitions and column orders checked by the regression. Actual PostgreSQL catalog: seven added, foreign-key audit still zero. Rolled back only the three new migrations, verified all seven were absent, reapplied all seven, and audit again printed zero. Full local Pest: 285 passed, 3,758 assertions, one skipped. TypeScript passed; 542 formatted files, 367 linted with zero warnings; PHPStan zero errors; Pint passed; module isolation zero references; token audit `TOTAL {}`.

## Screenshots and browser

Database-only change. Previous real application render and workflow evidence is separate; no visual change in this slice. Actual PostgreSQL query-plan evidence below.

## Self-review

Each index maps to a specific equality filter and default order. Existing supporting prefix indexes were not removed: foreign-key support and other queries may rely on them. Both descending date/ID sorts can scan the ascending B-tree backward. No changes to existing migrations or data access predicates, no generated code or client modifications.

## Data

Disposable seeded PostgreSQL only. For planner inspection, added 12,000 synthetic rows each in delivery records, tickets, tasks and enquiries, and 6,000 projects, using existing valid reference IDs and fictional strings. No customer data or owner database used. Analyzed these tables, no planner settings forced.

## Speed

Representative direct filter/order branches were explained on the same PostgreSQL data before and after. Every new index was chosen by the default planner after the migration:

- Register: existing bitmap heap/index scan and sort → backward scan of new kind/order index.
- Support created and updated lists: sequential scan and sort → backward scan of new date-order indexes.
- Portfolio stage: primary-key scan/filter → new tenant/stage/order index.
- Task owner and sprint: primary-key scan/filter → new project/owner and project/sprint indexes.
- Enquiry status: sequential scan and sort → backward scan of new status/received index.

The representative enquiry filter is not the full derived contact-directory union/window query; no claim that the new index eliminates that query's derived sorting. This is access-plan evidence, not a production latency benchmark. Added indexes increase write cost and ordinary blocking index builds require a populated staging rehearsal and suitable maintenance window before upgrading an existing production installation.

## Questions and gaps

Other main list families (Finance, People, Publishing, Media, etc.) still need an audit of their default predicates and existing index coverage, plus representative load checks. Keep the broader query-budget work separate.

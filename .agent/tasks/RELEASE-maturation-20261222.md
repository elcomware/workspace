# Workspace release maturation — acceptance plan

Owner direction: finish the original T01–T15 and all subtasks, premium staff and client experiences, a mature public marketing website, measured optimisation, and repeatable staging with and without containers. No random redesigns or claims based on green CI alone.

Baseline: main `801cfc89903b3d256c68632b36f20a6731054473`. The evening readiness report records 510 passed SQLite tests, 18 expected skips, 104 staff route checks and a synthetic restore. That is a starting point, not a production sign-off.

## Release sequence and goals

| Gate | Goal                                                 | Required evidence                                                                                                                                               |
| ---- | ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M0   | Freeze the scope and establish a repeatable baseline | Traceable ledger for T01–T15/subtasks, route and role inventory, current runtime and exact commit; record all gaps                                              |
| M1   | Complete legitimate business workflows               | End-to-end prior task acceptance, permission and cross-tenant negative tests, fiscal-year configuration and historical consistency                              |
| M2   | Finish premium staff and client experiences          | Every screen and important action inspected in actual browser, EN/FR, light/dark, desktop and phone; screenshot evidence and real workflow outcomes             |
| M3   | Make the public website a mature marketing showcase  | Every canonical and published EN/FR page, real offer and landing journeys, accessible media/forms/navigation, truthful copy, SEO and publication state verified |
| M4   | Establish measured performance and maintainability   | PostgreSQL + Redis query/payload/cache/queue tests and browser timings, regression checks, architecture review                                                  |
| M5   | Prepare two equivalent staging distributions         | Immutable assets, container and native install/recovery instructions, isolated rehearsals, health checks, permission and security checks                        |
| M6   | Integrated release acceptance                        | Exact candidate CI green, independent review, final cross-role workflow and security/performance evidence; release manifest, remaining owner decisions          |

Order: M0 first; M1 and M2 by bounded workspace slices, M3 by page family, M4 baseline before changes and retest every affected slice. M5 build preparation can run independently; staging activation is gated by M6 and an approved host. Branch, review and merge only independently verified slices; no direct main commits, force pushes, workflow/lock changes or silent workarounds.

## M1 — original task ledger

- T01 legal entity, jurisdiction packs and effective configuration; T02/T02b unique reference patterns, restarts and concurrent allocations.
- T03/T04 books and statements: opening balances, periods, posting, reversal, drill-down and export; historical balance and audit invariants.
- T05 banking import, reconciliation, cash position and forecast; T06 VAT and T07 payroll: effective dated configurable values, calculations, review and export where approved.
- T08 governance, policies, data protection, controls and calendar; T09 multi-currency and consolidation: precision, exchange-rate provenance and eliminations.
- T10/T10a/T10b shared visual language, formats and mobile tables; T11/T11a client project experience, invitations, approvals and secure files.
- T12 main shell vs workspace shell, contextual menus once, process health; T13 public marketing, lead attribution and published pages; T14 speed; T15 both languages everywhere.
- Read every task and prior report, map each acceptance criterion to a test or observed workflow and mark verified, open or owner-blocked. Do not relabel planned work accepted just because a related feature exists.

Owner decisions that must not be invented: official statutory rates and filing rules, opening figures, FX/consolidation and finance posting authorisation, visitor consent policy and revenue attribution, real provider credentials and hosting. Use synthetic data and safe configuration/test paths; never touch denied posting files or bypass restrictions. Keep real provider sends and actual production accounts offline.

## M2 — premium experience

Audit all staff destinations and internal workspaces (Direction, Marketing, Sales, Delivery, Operations, Finance, People, Publishing, Governance, Settings), plus client entry, invitation, project, approvals, messages, files and account flows. Include auth, empty/loading/error/permission states, modals, dropdowns, tooltips and document preview/printing.

Use existing shared components and approved visual tokens: cream surfaces, subtle chiselled pressed states without edge bars, compact summary cards and useful adjacent content, real coloured provider/icon identities, consistent native-looking controls, clear focus and contrast. No duplicated shell tabs; common destinations within three actions. Use short French labels, no clipped strings, avoid prose where a help tip fits. Document headers use correct logo/name/small tagline under the name only, physical page footers at paper bottom. Test actual create/edit/save/refresh/permission and keyboard workflows, not static screenshots alone.

## M3 — public marketing

Audit 60 fixed EN/FR canonical routes (30 families), enabled published dynamic pages and nine active catalogue offers. Correct demo language, retired content fallback, truthful concept versus actual work labels, recruiting copy and privacy statements without inventing claims. Dedicated offer journeys, intentional page CTAs, enquiry prefill/source/campaign binding, published-only sitemap and metadata, language alternates, and media/resource downloads. Keep draft/unpublished content private and never fabricate client proof or conversion/revenue metrics. Use existing brand direction and media slot ownership. Validate keyboard/mobile menus, form feedback, downloads, EN/FR, responsive desktop/phone, and page speed.

## M4 — performance and architecture

Start with measurements, not speculative sweeping rewrites. Profile every route and ordinary/complex representative workloads with real PostgreSQL and Redis, production assets, scoped synthetic datasets of 25/500/10,000 rows. Record exact revision, fixtures, runtime, cache state, normalized SQL without sensitive bindings, count, durations, payload, peak memory and plans. Existing query-budget and route-level lazy loading tests are foundations.

Targets: ordinary lists/overviews <=30 SQL queries, query growth <=2 between equivalent paginated requests, max 100 rows/page; warm p95 <=500 ms ordinary / <=1 s complex, 30 warmup then >=100 samples at 1/5/20 concurrent sessions and 10-minute soak; no failed valid requests, uncontrolled memory growth or >15% regression. Browser mobile LCP <=2.5 s, CLS <=0.1, representative interaction <=200 ms; initial compressed JS <=250 KiB, CSS <=100 KiB. Measure documented exceptions on exact hardware rather than promise production speed.

Priorities: duplicate shared Inertia and public-slot reads, unbounded People/Payroll/Delivery/Sales datasets, Lead import loading all historical contacts, synchronous heavy export/import/report work. Background operations acknowledge <=500 ms with observable completion, scoped permissions, retries and idempotence. Verify tenant cache isolation, after-commit invalidation and rollback/concurrent reads on Redis. Use shared abstractions and contracts, targeted decomposition of oversized touched components, no architecture churn for its own sake. Preserve financial correctness and authorization.

## M5 — staging preparation

Container: reproducible production build, pinned compatible PHP/PostgreSQL/Redis runtime, separate web/worker/scheduler services, persistent private data volumes, non-root runtime and health checks. Native: equivalent nginx/PHP-FPM, PostgreSQL/Redis, systemd workers/timers, releases/current layout and atomic rollback instructions. Both use a private synthetic database, unique keys, no public exposure, no production credentials, no seeders in real environment. Document env, dependencies, storage, backups/restore incl. key handling, migration/rollback limits, HTTPS ingress, logging, and full smoke checks. Validate build, boot, health, authenticated flows, worker, scheduler, restart/restore and deployment rollback for both; if infrastructure is unavailable distinguish static validation from executed rehearsal.

## Definition of done and reporting

Each slice has scoped goal, failing/regression test first where relevant, complete repository checks, browser proof where visual, independent review and exact green PR, then merge if authorised. Record SHA, run links, checks, screenshots, timing/SQL evidence, test failures and deliberate limitations in the board reports. No claim of complete or green based on a draft, prior SHA, static screenshot or unrun check. Update the release ledger as each criterion closes. Final acceptance requires all actionable goals verified, all owner-dependent gates explicitly unresolved until supplied, and both staging modes actually rehearsed. A private staging package is not a production deployment.

## Owner-approved extension · 22 December 21:27 UTC

The owner approved a configurable evaluation system and asked for strategic objectives to cascade from company through departments/teams to each person's validated contribution, then roll up to strategic progress by People, Process and Purpose. Execute the linked [Performance and strategy cascade plan](RELEASE-performance-and-strategy-cascade-20261222.md) (P1–P7) as additional M1/M2/M4 acceptance before integrated M6 release. It does not replace or close any prior T01–T15, security, measured-performance or staging gates. Keep computed strategic actuals, employee performance grades and optional human-calibrated development matrix distinct.

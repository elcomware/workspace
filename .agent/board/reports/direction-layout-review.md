# Direction layout review — 24 December 2026

## What I did

Owner approved four visual concepts: Strategy overview, Business units, Legal entities and Reporting. Implemented the arrangement rather than copying illustrative values or inventing functionality.

- Strategy: opt-in horizontal contextual workspace navigation, existing strategic plan selector in a compact header, and independent summary/watchlist/perspective and decisions/check-in/quoted-work columns. Four compact KPI cells use the existing shared chart system. Other plan actions remain available. The mobile presentation puts decisions after summary. Existing record navigation, status, date and business semantics are preserved.
- Business units: existing selectable hierarchical tree, search retaining matching ancestors, 32/68 resizable workspace, actual lead/team and linked objective/indicator values and counts. No arbitrary extra data.
- Legal entities: content-height shared searchable register, 54/46 split and grouped inspector for identity, registration and country rules/accounting calendars. Existing edit, archive, primary and direct create/open behavior remain. No legal values added or changed.
- Reporting: compact portfolio metrics alongside actual sales stages, scoped invoices and receipts alongside task distribution, then existing project results table and export. Finance and document permission gates remain; the billing filters affect billing only. No private data in screenshot fixtures.
- Shared controls retain chiselled tokens and existing English/French and dark mode. Local styles only; no dependencies, lockfiles, workflow or schema changes. Addition of canonical EN/FR keys is mirrored through the existing translation generator.

## Checks

| Check                                         | Command                                                                                             | Real final output                                                                                                |
| --------------------------------------------- | --------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| PHP tests (isolated SQLite, no real database) | `vendor/bin/pest --parallel`                                                                        | `{"tool":"pest","result":"passed","tests":847,"passed":823,"assertions":19078,"duration_ms":78740,"skipped":24}` |
| TypeScript                                    | `./node_modules/.bin/tsc --noEmit`                                                                  | Exit 0; no output                                                                                                |
| PHPStan                                       | `vendor/bin/phpstan analyse --memory-limit=2G`                                                      | `{"tool":"phpstan","result":"passed","errors":0}`                                                                |
| Pint                                          | `vendor/bin/pint --test`                                                                            | `{"tool":"pint","result":"passed"}`                                                                              |
| Frontend                                      | `npm run check`                                                                                     | All 1175 files formatted; no warnings or lint errors in 487 files                                                |
| Client and SSR                                | `npm run build:ssr`                                                                                 | Client and SSR builds completed                                                                                  |
| Module isolation                              | `php scripts/agent/xmod.php`                                                                        | `0 refs`                                                                                                         |
| CSS tokens                                    | `python3 scripts/agent/tokenize.py <changed-css-files>`                                             | `TOTAL {} dry run`                                                                                               |
| Translation catalogues                        | `php scripts/agent/build-translation-catalogues.php --check`                                        | `en: 5356 translation keys; fr: 5356 translation keys; Translation catalogues are consistent.`                   |
| Layout source guards                          | `node --test scripts/agent/{direction-layout,legal-entities-layout,strategy-units-layout}.test.mjs` | 7 passed, 0 failed                                                                                               |
| Media doctor                                  | `php artisan media:doctor` after normal local storage link                                          | `Media storage is healthy.`                                                                                      |
| Fresh local seed                              | Normal `php artisan migrate --seed` on a new isolated SQLite fixture                                | Seeded Strategy and all modules with seeders; no production or development data touched                          |
| Owner database migrate                        | Not run                                                                                             | No migration in this change; never accessed owner's database                                                     |
| PostgreSQL index audit                        | Not run locally                                                                                     | Existing PostgreSQL hosted gate remains required; no schema changes                                              |

## Screenshots

Actual PHP 8.4 + Chromium 156 with the repository's synthetic demo seeding. The combined browser matrix tested all four routes in EN/FR, light/dark, 1440/1180/390 px (48 views) with zero page errors and zero viewport overflow. Verified desktop strategy column top alignment, compact metric count, and active contextual tab. Reporting interaction witness independently passed geometry, compact-phone order, billing-period selection and unaltered portfolio metrics. Screenshot archive is delivered privately rather than committed to public GitHub. A further overview-only compacting pass is tested in the same matrix using SCREEN=strategy; ensure its exact hosted checks are green before merging. The source guard complements, rather than replaces, real browser verification.

## Self-review against the guide

The four screens use proper role-aware controls, existing panels, shared charts, text and localized formats. Explicit owner-approved horizontal Strategy context views replace the old inner side rail for this page only. Source values remain authoritative (including synthetic authored record titles, which are content rather than interface labels). No new decorative color literals or fake chart values.

## Data

No migrations, seeders, production changes, live DNS, or deployment. No writes to real data. Only disposable seeded SQLite under the local review environment.

## Speed

Presentation-only; no additional queries, queue jobs, indexes or cache invalidations introduced. Existing bounded server payloads, filters and non-finance access rules retained.

## Questions and gaps

Owner may review the actual screens further. Native ARM staging and content approval are separate from this UI slice. Hosted CI must confirm the exact candidate before integration; no production-ready claim.

## Second visual pass — owner reference comparison (24 December)

The owner requested closer alignment with the four approved references. The follow-up keeps real records rather than the illustrative mockup data:

- Strategy: stronger unboxed header, compact 2×2 summary, continuous progress bars, distinct action/check-in headings, three-row previews with access to the full lists, status/progress columns and perspective guidance via help tips.
- Business units: explicit organisation root, compact connected tree with meaningful icons and a 28/72 resize split; selected unit leadership and team information above three compact metric cells and linked objective/indicator tables.
- Legal entities: read-only label/value groups with explicit Edit/Done actions for identity and registration, selected-entity badge next to the title, and separate rules/calendar group. Existing save and permission paths unchanged.
- Reporting: compact portfolio and pipeline row, grouped monthly invoice bars, real circular task distribution and adjacent legend, then project performance. Billing-only filter scope preserved.

Fresh local evidence: four desktop captures at 1586×992 and four phone captures at 390 px; no horizontal overflow or page errors in those views. Strategy layout/top alignment and 4 KPI cells, selected business-unit links, grouped entity fields and reporting geometry passed. Reporting's browser test additionally verified circular donut, phone ordering, period selection and billing scope. Full SQLite Pest returned 823 passed, 24 skipped, 19,078 assertions. TypeScript passed; npm check reported 1,176 formatted files, zero warnings/lint errors across 487 files. Layout guards: 10 passed, zero failed. Translation check: 5,359 keys per locale; CSS token check empty and module isolation 0 refs. These captures use a disposable synthetic database; they are not production screenshots. The owner receives the actual revised captures for visual comparison. Hosted CI on the updated commit remains required.

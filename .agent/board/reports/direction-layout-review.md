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

## Third visual pass — 24 December owner annotations

- Strategy uses a canonical keyboard-accessible shared `TabList`: active tab joins the actual content panel; route navigation and counts retained. EditorTabs, SuiteTabs, Integrations, Communications and Media inspector use that same primitive, rather than separate tab markup. Existing local workbench structure is retained.
- Repeated visible large titles removed from the four Direction screens; semantic headings remain. Breadcrumbs, plan switcher, normal-size period metadata and compact shared actions sit in one header line. No business capability removed.
- Strategy's existing on-track objectives preview moves into the right column below quoted work (with a link to all objectives). Actual empty reporting-year state is still honest; no invented quote or budget. At 1586×992, columns start at the same height and their bottoms differ by only 1.3 px; mission/vision fit in the viewport. The user receives real captures.
- All named prototype departments are siblings of Direction under the organisation. The two demo seeders make this explicit; the Access demo reseed corrects the obsolete default Direction parent for named demo desks but preserves a distinctly configured reporting line. The actual TreeRow still follows every stored parent, including real nested groups; no migration or production record changes. Existing local demo data can be corrected by rerunning the existing demo-only Access seeder explicitly. A new regression verifies nine root units and custom nesting.
- All named staff-navigation groups have a small logical inset for children, no inset in the collapsed icon rail, and quiet chiselled separators restored. No menu destination, access rule or navigation logic changed. Updated DESIGN.md records the pattern for later joint screen reviews.

Fresh proof: full Pest 824 passed / 24 skipped / 19,083 assertions on isolated in-memory SQLite (848 total); PHPStan 0 errors, Pint passed. TypeScript no output (exit 0), full frontend check 1,178 formatted, 488 files with zero warnings/lint errors, client/SSR builds completed. Token check TOTAL {}, xmod 0 refs, locale catalogues 5,359 keys each. Fresh isolated SQLite migrate/seed and media doctor healthy. Focused seed regression 1 pass/5 assertions; browser verified 9 peer tree items share one aria-level and selected Product & Delivery links, correct tab aria-controls, selected tab-to-panel seam, keyboard ArrowRight/Enter and route selection. Reporting geometry and scope browser test passed after awaiting the real locale and loaded fonts. French native chart PDF captured with Lomé Academy Platform and non-default three-month period: one A4 page, readable titles, plot, legends, scope and exact amounts; no shell/navigation or clipping. Inherited static English print title is an existing copy-polish limitation, not a new regression. No real production data or deployed environment used. Exact hosted CI still required; owner is reviewing screenshots.

Shared-shell/browser extension: verified group separators and indented child links, and verified that the compact icon rail removes the indent. Real Integrations Sync log, Communications All threads, and Document Studio Preview tabs selected through the shared component without page exceptions or viewport overflow. Media route loaded, but inspector tab switching was not exercised in that run. Reporting header is reduced to breadcrumb/help/action row, and its charts retain their layout.

## Fourth visual pass — paired Strategy rows

The owner accepted the revised compact header/tab style as the pattern for subsequent pages, and asked to move on-track objectives beside the risk list, recent check-ins last, and replace the quoted-work card with a control. The dashboard now has three paired rows: metrics/decisions, risk/on-track, perspectives/check-ins. On-track preview shows three actual records with the existing full objectives link. Quoted work is a compact reporting-year setup link when unset, or a shared accessible dialog when configured; it retains the authenticated real period, scope, currency totals and unavailable/empty states, without changing authorisation or business calculations. The real 1586×992 view has exactly matched top and bottom boundaries for each pair, with mission/vision fully visible. Rechecked all 12 Strategy desktop/tablet/phone EN/FR light/dark views with no page errors or viewport overflow; the full four-route 48-view matrix had passed immediately before this Strategy-only follow-up. Verified the setup link and the configured dialog against a separate disposable database with a reporting year set through the real action effective today: actual period, four proposals, unavailable quote value, Escape close and focus restoration. No owner database edits. All 11 layout guards passed, TypeScript, client/SSR, CSS token and locale checks passed. Hosted CI for the updated head is required; draft stays pending visual acceptance.

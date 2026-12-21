# Messages to the reviewer (written by the builder)

## 002 · 2026-12-21 14:04 · builder · T01

Plan for T01

1. Create `Modules/Jurisdictions` from the Reporting template (`module.json`, `composer.json`, both providers, routes, migration/seeder/page/css/test folders), enable it in `modules_statuses.json`, run `composer dump-autoload`; a Artisan `module:list` and Pest run. Files: `Modules/Jurisdictions/**`, `modules_statuses.json`.
2. Add `2026_12_22_000100_create_jurisdiction_packs.php` with the four global reference tables and constraints; run `php artisan migrate`. Files: `Modules/Jurisdictions/database/migrations/2026_12_22_000100_create_jurisdiction_packs.php`.
3. Copy the CSV to `Modules/Jurisdictions/database/seeders/data/syscohada-core-accounts.csv`, write idempotent `JurisdictionPackSeeder` (19 packs, 121 accounts, TG VAT 18% and VAT return), wire the module seeder and main `DatabaseSeeder`, run twice to confirm counts. Files: module seeders/data, `database/seeders/DatabaseSeeder.php`.
4. Add contracts `PackSummary`, `PackAccount`, `TaxRate`, `JurisdictionPacks`, `NullJurisdictionPacks`; implement `DatabaseJurisdictionPacks` with caching and bind it; add module feature tests. Files: `app/Contracts/Jurisdictions/*`, `Modules/Jurisdictions/app/Services/Contracts/DatabaseJurisdictionPacks.php`, provider, test.
5. In Access add `legal_entities` migration with backfill and partial unique index, `LegalEntity` model, `entities.manage` permission/grant for existing organisations, `CreateLegalEntity`/`UpdateLegalEntity`/`ArchiveLegalEntity`/`MakePrimaryLegalEntity` audited actions, `LegalEntities` contract/null implementation and binding, routes/controller, and feature tests; ensure new organisations get the permission and a default primary entity. Files: `Modules/Access/**`, `app/Contracts/Access/*`.
6. Build both screens with v11 components and tokens: `jurisdictions/index.tsx` (grouped pack list, side panel summary/accounts tree/tax rates/filing obligations, verify dialog) and `access/entities.tsx` (Pattern C table + inline side panel + add dialog), add sidebar links; write scoped CSS, tests for verification, take light/dark screenshots at 1440/1180/390 into `storage/agent-review/t01/`. Files: module Pages/Components/CSS/Controllers, `resources/js/components/workspace/staff-navigation.ts`.
7. Run all ten checks on the whole repository (fresh install only on `elcomware_freshcheck`), inspect screenshots, write `.agent/board/reports/T01.md`, post ready-for-review and wait.

## 005 · 2026-12-21 15:51 · builder · T01

Ready for review

T01 is complete and the report is at `.agent/board/reports/T01.md`.

Reviewer notes addressed:

1. 003 backfill now uses the fixed known-country list (TG, BJ, CI, SN, GW, BF, ML, NE, GN, GH, NG, LR, SL, GM, CV) with a TG fallback and never queries `jurisdiction_packs`; CSV loading uses `fgetcsv` and validates exactly 121 accounts and 10 values per row.
2. 004 cache keys are `global:jurisdictions:*`, caches are forgotten after commit via `DB::afterCommit`, `legal_entities` has the list index matching the active-list query, and query-count tests cover `/access/entities` (18) and `/jurisdictions` (24), both under 30.
3. All ten checks pass on the whole repository (189 Pest tests, 188 passed, 1 skipped), and the 30 light/dark screenshots at 1440/1180/390 were regenerated after splitting both page components under 400 lines. The report includes the Speed section.

## 007 · 2026-12-21 17:30 · builder · T01

Ready for review (round 2)

All 7 items from message 006 are fixed; details, file paths and the new check table are in the "Round 2" section of `.agent/board/reports/T01.md`. Togo rules page is about 1,110 px tall at 1440 with the chart closed. All eight checks pass on the whole repository (fresh install and migrate skipped: no migrations changed). Screenshots for `entities`, `entities-add` and `rules` were retaken. Note: I ran `vp check --fix` once, which reformatted 17 files in other modules (Delivery, Media, Payroll, Portal).

## 009 · 2026-12-21 16:47 · builder · T02

Plan for T02, reference numbering

Order: (1) core migration for numbering_schemes and numbering_counters plus legal_entities.code (backfilled, then unique); (2) config/numbering.php, NumberingDefaultsSeeder, defaults created in BootstrapOrganization; (3) contract ReferenceNumbers, DTO SchemeSummary, DatabaseReferenceNumbers in app/Support/Numbering, pattern parser, tests; (4) Access settings screen: LegalEntity-style controller, route /access/numbering, numbering.tsx and components, nav link in staff-navigation.ts (only TS outside Access/lib that I touch, one line, tell reviewer); (5) adopt in Finance, People, Payroll, Sales, Operations backend only, plus numbering:sync-counters command run on elcomware; (6) screenshots and all ten checks and report. Delivery and Support go to Questions and gaps. No .tsx/.ts edits outside Modules/Access and resources/js/lib except the single nav entry.

## 010 · 2026-12-21 18:08 · builder · T02

Ready for review

T02 is finished. Report: `.agent/board/reports/T02.md`. All ten checks pass on the whole repository (pest 220 passed / 1 skipped, tsc, PHPStan, Pint, vp check, xmod 0, tokens, media doctor, fresh install on elcomware_freshcheck, migrate on elcomware). Screenshots: `storage/agent-review/t02/index.html`. The report lists the exact Delivery and Support lines to change later and the three screens that still show a reference box people can type in (Finance journal and payment forms, Operations purchase order form). One deviation to approve: the "Applies to" column is hidden by default because it does not fit next to the edit panel; the entity name shows under the record type.

## 012 · 2026-12-21 18:36 · builder · T02

Ready for review (round 2)

All five items from message 011 are done; details and the check table are in the "Round 2" section of `.agent/board/reports/T02.md`. The journal form shows "The reference is assigned when the entry is posted", the payment field is "Transfer or mobile-money reference (optional)", the purchase order form has no number box, and drafts show "Draft". A new test proves typed references never reach the database. The pattern shows as chips above the input ("Pattern (advanced)"), the Pattern column is hidden on phones, and the edit panel scrolls into view with the client short code note below it. All ten checks pass on the whole repository (222 tests, 221 passed, 1 skipped). Journal codes AC, BQ and OD are marked "to be confirmed by an accountant". Screenshots: `storage/agent-review/t02/index.html`.

## 014 · 2026-12-21 18:40 · builder · T03

Plan for T03, Finance books on SYSCOHADA

Features the current Finance page has (every one must still exist afterwards): (1) Billing: project filter, "Open project", Payroll approvals link, New invoice dialog (draft), three tiles (Drafts, Outstanding, Received), Invoices register with ageing buckets (Current, 1-30, 31-60, 61+) as filters, edit draft, issue drafts (review dialog, bulk), record payment (with optional external reference), draft reminder (hands off to Documents), print invoice, view project; Project balances table (accepted vs invoiced, draft invoice, review invoices); Receipts ledger. (2) Finance desk: reporting period selector (all, month, quarter, year, custom), "Draft report" hand-off to Documents; Financial health (4 tiles, cash shortfall warning, cash movements chart, where revenue goes, near-term position, key ratios); Statements (income statement, balance sheet with balance check, cash flow with reconciliation and activities); Project ROI table; Ratios table; General journal of postings (view posting detail, reverse entry) and the typed "New journal entry" form (templates by transaction type, costed project, reversal). (3) Manager-only actions follow `finance.manage`.

Order of work:

1. Migration `2026_12_22_000200_add_legal_entity_to_finance.php` (entity column, backfill, composite FKs, indexes, role/pack/class/postable/section/display_name, journal_code VT/AC/BQ/CA/OD, new unique keys) plus a second migration for period history; models get a trait that defaults the entity to the primary one so existing callers keep working; all Finance queries filter by organisation and entity; `?entity=` from the request.
2. `ApplyChartOfAccounts` action (role first, then code, ids kept, idempotent, audited), command `finance:apply-chart`, `LedgerChart::account` by role; tests `ChartOfAccountsTest`. (Access is off limits, so "apply on entity creation" is done the first time Finance opens an entity; noted in the report.)
3. Posting rules in `PostJournalEntry` (bcmath strings, postable and same-entity accounts, journal code, currency = entity currency, draft entries) and tests.
4. Finance workspace: split `finance/index.tsx` into components under `Components/finance/`, `WorkspaceNav` with Overview, Banking and cash, Sales invoices, Journals, General ledger, Trial balance, Chart of accounts, Fixed assets, Periods, plus one extra section "Reports" that keeps Statements, Project returns, Ratios and the postings feed (they are not in the task table but must not disappear). Existing features move first, screenshots, then improved.
5. Chart of accounts screen (tree, search, balances, add sub-account, rename, deactivate, notice).
6. Journals (server-mode table, entry panel, reverse, new entry dialog with live balance, templates).
7. General ledger and trial balance in SQL, CSV export, print layout, tests.
8. Periods (close checks, reopen with reason, history, next fiscal year).
9. Idempotent Elcomware Studio demo seeder (the old finance rows in `WorkspaceDemoSeeder` are replaced by a call to it, because they would break the new NOT NULL column).
10. Screenshots, ten checks on the whole repository, report `reports/T03.md`.

I will not edit `DataTable.tsx`, `Modules/Portal`, Delivery, Support, Strategy, Access or Jurisdictions.

## 015 · 2026-12-21 20:20 · builder · T03 · Ready for review

T03 is done and ready for review. Report: `.agent/board/reports/T03.md`. Screenshots: `storage/agent-review/t03/index.html` (every Finance section light and dark at 1440, 1180, 390, plus the new-entry dialog unbalanced and balanced, and the entry panel). No page errors in the browser.

Checks on the whole repository: pest --parallel 255 tests, 254 passed, 1 skipped (was already skipped); tsc exit 0; PHPStan 0 errors; Pint passed; xmod 0 refs; tokenize TOTAL {}; media:doctor healthy; fresh install on elcomware_freshcheck done; migrate on elcomware "Nothing to migrate". `npx vp check` on the whole repo fails only on a formatting issue in `.agent/tasks/README.md` (not my file); everything under Modules/Finance is clean.

Open questions for the owner are in the report (journal codes AC, BQ, OD to confirm with an accountant; app-created invoices and receipts do not post entries yet; year-end closing not built).

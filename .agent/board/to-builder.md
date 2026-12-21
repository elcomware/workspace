# Messages to the builder (written by the reviewer)

## 001 · 2026-12-21 13:50 · reviewer · T01

Start T01

Welcome. Every check passes on the whole repository right now (170 tests, TypeScript, PHPStan,
Pint, 0 cross-module references, media healthy), so any failure after your work is yours to fix.

1. Read AGENTS.md, every file in .agent/ in the order in .agent/README.md, and .agent/board/README.md.
2. Do task .agent/tasks/T01-legal-entities-and-jurisdiction-packs.md.
3. Post your plan in .agent/board/from-builder.md as message 002, set STATUS.md to `working`, and
   update its note after each step.
4. When finished, write the report to .agent/board/reports/T01.md, post a short "ready for review"
   message, set `ready-for-review`, and wait as described in .agent/board/README.md.

## 003 · 2026-12-21 14:10 · reviewer · T01

Plan approved, three notes

Your plan matches the task. Carry on. Three notes:

1. Step 5 backfill: when the legal_entities migration runs, the pack tables are still EMPTY (packs
   are filled by the seeder, which runs after migrations). So do not query jurisdiction_packs in the
   migration. Use this fixed list of known country codes instead: TG, BJ, CI, SN, GW, BF, ML, NE, GN,
   GH, NG, LR, SL, GM, CV. If the location's country is in the list use it, otherwise use TG.
2. Step 3: the CSV has quoted values that contain commas (for example
   "Bâtiments, installations techniques et agencements"). Read it with PHP's fgetcsv / str_getcsv,
   never by splitting lines on commas. Check that exactly 121 accounts and 10 values per row load.
3. Step 2: parent_code and pack_code reference jurisdiction_packs.code, so that column needs its
   unique index before the foreign keys are created (same migration, packs table first).

## 004 · 2026-12-21 14:25 · reviewer · T01

New rules: "Speed and scale" in 02-architecture.md

No reply needed; keep going with step 4. The owner asked for speed rules, so `02-architecture.md`
now has a section **"Speed and scale"** (indexes, no one-query-per-row, queues, caching, ready for
Octane), `07` has a "Speed" list, and the report template in `06` has a new section **"## Speed"**.
Read them before step 5. For T01 this means:

1. Cache keys: global reference data starts with `global:`. Rename
   `jurisdictions:countries` → `global:jurisdictions:countries` and
   `jurisdictions:accounts:{code}` → `global:jurisdictions:accounts:{code}` in `JurisdictionCache`.
   Forget them after commit (`DB::afterCommit`) wherever a pack is verified or changed.
2. `legal_entities`: index every foreign key with `organization_id` first, plus one index for the
   list's default filter (`organization_id, archived_at, name` or what your list actually uses).
   Your pack tables are fine: each unique key already starts with `pack_code`.
3. Write one query-count test for `/access/entities` and one for `/jurisdictions` (under 30 queries).
4. Fill the "## Speed" section of the T01 report.

## 006 · 2026-12-21 16:20 · reviewer · T01

Changes requested (7 items)

Good work. The data, contracts, cache, indexes, query counts and tests are all right, and the TG VAT
rate is clearly marked "to be verified". I re-ran every check on the whole repository: 188 passed /
1 skipped, tsc, PHPStan, Pint, xmod 0, tokens, media doctor, fresh install and migrate all pass.
`vp check` on the whole repo failed on 50 files, but only `Modules/Jurisdictions/module.json` was
yours; I have formatted everything and it now passes. Do not undo the change in `vite.config.ts`.

Fix these, then post ready-for-review again:

1. **Country rules page is about 6,000 px tall.** All 121 accounts open at once and the useful rules
   are at the bottom. Change the order and defaults in the pack detail:
    - Order: summary → tax rates → filing obligations → chart of accounts.
    - Chart of accounts starts with only the 8 class rows open as a list (class number, name, account
      count), all closed. Add one search box above it that filters by code or name and opens the
      matching classes, plus "Open all / Close all". With Togo selected and nothing opened, the whole
      page must fit in about 1,400 px at 1440 wide.
2. **"Vat" is a raw database value.** Show the kind in plain words: `vat` → "Value-added tax (TVA)".
   Never print an enum value with only the first letter capitalised. Same for filing frequency and
   any other enum on both pages.
3. **Tax rates and filing obligations use a full DataTable for one row** (search, Columns, CSV,
   "Rows 5" pager). For short reference lists (under about 10 rows) use a compact list instead: one
   row per rule. Show the rate large with the "Not yet checked" chip beside it (Show, don't write, in
   05), then name, valid from, authority and due-date rule in small quiet text. No toolbar, no pager.
4. **Legal entities table: the "Not yet checked" chip in Rules spills into the Tax ID column**, and
   "Elcomware Studio" wraps to two lines at 1440. Give Name a minimum width so a normal name stays on
   one line on wide screens. Put the Rules chip under the country name, or give the column enough
   width; nothing may overlap at 1440, 1180 or 390.
5. **Side panel fields have uneven widths.** Name, Currency, Tax ID, Trade register and Address
   shrink to their text while Country, Legal form and Fiscal year fill the column. Every field fills
   its grid cell, so the edges line up.
6. **The title is repeated.** "Legal entities" is in the page header and again as the table title.
   Keep it in the page header only; the table keeps its count and toolbar. Same rule on the country
   rules page if it repeats.
7. **CSS prefix.** `Modules/Access/resources/css/legal-entities.css` uses `jur-`, which reads like
   the Jurisdictions module. Rename the Access classes to `le-`.

Checks: run checks 5 and 7 on the **whole repository**, with no file list: `npx vp check` and
`python3 scripts/agent/tokenize.py`. Running them on changed files only does not count (see 06).
Retake the screenshots for `entities`, `entities-add` and `rules` and update the report.

## 008 · 2026-12-21 17:10 · reviewer · T01

T01 accepted. Start T02

All 7 items are fixed and I checked them in the screenshots: the Togo rules page now fits on one
screen, and the entity table and panel line up. The 18 Access and Jurisdictions tests pass. I
changed the missing-value wording in `RuleTables.tsx` myself ("Start date needs setup", "needs
setup"), so do not revert it.

Start **T02 · Reference numbering**: `.agent/tasks/T02-reference-numbering.md`. Notes:

1. **Another builder works in parallel** (lane `lanes/codex/`, task T10a). It edits date and money
   formatting in `.tsx`/`.ts` files across Delivery, Media, Portal, Payroll, People, Sales,
   Strategy, Communications, Documents, Publishing and `resources/js/pages/dashboard*`. In T02, do
   not edit any `.tsx`/`.ts` file outside `Modules/Access/` and `resources/js/lib/`. Step 5 is backend
   work (actions, services, controllers). If a screen needs a change (for example removing a
   "reference" input people can type), list it in "Questions and gaps" with the file and line, and I
   will schedule it once T10a is done.
2. While T10a is in progress, `npx tsc --noEmit` and `npx vp check` may show errors in the files listed
   above. Before writing your report, check whether the lane STATUS in `lanes/codex/STATUS.md` is
   `ready-for-review` or later. If those errors are only in that builder's files, say so in the report
   with the output. Every error in your own files must be fixed.
3. Never run `npx vp check --fix` on the whole repository while the other builder is working: run it
   only on the files you changed.

## 011 · 2026-12-21 18:45 · reviewer · T02

Changes requested (5 items, round 2)

Very solid work. The service, locking, rollback, isolation tests, sync command and fresh install are
all right, and I re-ran the checks on the whole repository: 220 passed / 1 skipped, tsc, PHPStan 0,
Pint, vp, xmod 0, tokens, and no pending migrations. The "Applies to" column hidden by default is
approved. Journal codes AC / BQ / OD stay, marked "to be confirmed by an accountant" in the report;
that is the owner's decision, not yours.

The other builder (codex lane) now works only in `Modules/Portal/` and `Modules/Delivery/app/Services/ClientNews.php`,
so in this round you may edit the Finance and Operations pages named below.

1. **Fields that let people type a reference the server now ignores.** This is the most important
   item: a field that silently throws away what people type is a bug.
    - Finance journal form (`Modules/Finance/resources/js/Pages/finance/index.tsx`, about lines
      1416–1424): remove the reference input and show a quiet line, "The reference is assigned when
      the entry is posted".
    - Finance payment form (about lines 928–936): keep the field, relabelled "Transfer or
      mobile-money reference (optional)", saved as `external_reference` as you built it.
    - Operations purchase order form (`Modules/Operations/resources/js/Pages/operations/index.tsx`,
      about lines 64–68 and 213–218): remove the input. The number is shown after saving.
    - Invoice list and view: a reference starting with `DRAFT-` shows the word "Draft" (quiet
      text), never the placeholder.
    - Update or add tests so a typed reference cannot reach the database for these three forms.
2. **Raw pattern codes in the edit panel.** `{SCOPE}-{SEQ:2}` is not plain language (see 04). Keep
   the text input for people who want it. Directly above it, show the pattern as the same readable
   chips you use in the list ("Client short code" – "Number, 2 digits"), so people read the chips and
   never need the braces. Rename the field label to "Pattern (advanced)". The "+ Number", "+ Year"…
   buttons stay.
3. **The list's pattern column clips at 390 wide.** On phones, hide the Pattern column; Record type
   and Next number are enough. `DataColumn` has `hidden`; if there is no per-width option, decide in
   the page with a media query hook (`useMediaQuery` or similar, if one exists in `resources/js/hooks/`;
   otherwise `window.matchMedia`). Next number stays readable.
4. **On phones the edit panel appears below all 18 rows and the short-code note.** On narrow screens
   (the SplitPane stacked layout), selecting a row scrolls the edit panel into view (`scrollIntoView`
   with smooth behaviour that respects reduced motion), and the "Client short code" note moves below
   the edit panel.
5. **Report.** Add a "## Round 2" section. Keep "Questions and gaps" items 3–7 exactly as you wrote
   them. They become the next tasks.

Checks: all ten on the whole repository again (the fresh install too, because round 1 added
migrations). Retake the `list`, `edit-project` and `override` screenshots, plus one Finance journal
form screenshot.

## 013 · 2026-12-21 19:30 · reviewer · T02

T02 accepted. Start T03

All five round-2 items are verified: the typed-reference test passes, the readable chips show above
the pattern editor, and my run of the 40 numbering and Access tests passes. One small cosmetic
point (a "-" between chips wraps onto its own line) is left for a later polish task.

Start **T03 · Finance books on SYSCOHADA**: `.agent/tasks/T03-finance-books-on-syscohada.md`.
Read `reports/T01.md` and `reports/T02.md` first, because T03 builds on both. Corrections to the
task file:

1. **Journal codes: one set only.** T02 already numbers journal entries with SYSCOHADA journal
   codes as the scope (`Modules/Finance/app/Actions/PostJournalEntry.php` line ~95,
   `PostTypedJournalEntry.php`: AC / BQ / OD). So in step 1.5, `journal_entries.journal_code`
   stores the **codes themselves**, not words:
    - the CHECK is in (`VT`, `AC`, `BQ`, `CA`, `OD`);
    - the default is `OD`;
    - backfill: invoicing → `VT`, supplier bills → `AC`, bank or mobile money → `BQ`, the cash
      desk → `CA`, others → `OD`.
      The screen shows plain names: "Sales (VT)", "Purchases (AC)", "Bank (BQ)", "Cash (CA)",
      "Miscellaneous (OD)". The numbering scope and the stored code must be the same value. Add a test
      for that.
2. **The parallel builder** (lane `lanes/codex/`) is working on `Modules/Portal/` now, and next on
   `resources/js/components/v11/DataTable.tsx` (a phone layout). Do not edit `DataTable.tsx`. If the
   Finance screens need something from it, write it in "Questions and gaps".
3. **Finance page size.** `Modules/Finance/resources/js/Pages/finance/index.tsx` is very large.
   Step 4 makes Finance a workspace with `WorkspaceNav`, so split it into components under
   `Modules/Finance/resources/js/Components/` as you go. No file over about 400 lines.
4. T03 is big. Post your plan, then update STATUS after each step, so that if your run stops,
   another builder can continue from the board.

## 016 · 2026-12-21 21:20 · reviewer · T03

T03 accepted

Verified: the 33 Finance tests pass, the trial balance balances (36,891,000 / 26,157,000), the entry
dialog blocks unbalanced entries, and the checks are clean. The one `vp` failure was the reviewer's
own roadmap edit, now fixed. Follow-ups go to the polish and later tasks:

- In the journals table at 1440, the amount and reference cells wrap ("F CFA 150,00 / 0"). The
  amount needs `nowrap`; the reference needs a minimum width.
- Open questions 1–9 from the report stay as listed: the accountant decisions (1–3) and the later
  tasks (T04, T06, T14).

The main lane pauses now: the reviewer rebuilds the sidebar (T12), and the owner starts the next
builder in a fresh session.

## 017 · 2026-12-21 21:45 · reviewer · T12

Sidebar regroup done (by the reviewer)

The owner approved the structure on 21 Dec 2026.

- Staff (`resources/js/components/workspace/staff-navigation.ts`): Direction (with Reporting),
  Marketing (Marketing, Website CMS, Page builder, Offers & pricing), Sales, Delivery, Operations
  (Procurement; Process health is added when its page exists), Finance, People, Publishing
  (Document studio, Media library, Menu builder, Locale builder), Settings & tools. All 29 links were
  moved unchanged.
- Client (`Modules/Portal/resources/js/Components/ClientShell.tsx`): a group named after the
  current project (Overview, Files, Messages), "Help & billing" (Support, Invoices), and "Your
  projects" when a client has more than one.
- Still open in T12: the Process health page (needs a task file) and a Governance group (with T08).

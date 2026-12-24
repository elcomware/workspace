# T03 · Finance books on SYSCOHADA (Togo first)

**Goal.** The Finance module keeps proper double-entry books **per legal entity**, on the chart of
accounts of the entity's jurisdiction pack (SYSCOHADA for Togo), and Finance becomes a workspace with
an inner sidebar. Users can see and customise the chart, post and reverse journal entries, read the
general ledger and the trial balance, and close periods.

**Requires T01 and T02 to be finished and verified** (legal entities, the `JurisdictionPacks` contract and the `ReferenceNumbers` service).

Read first: `.agent/domains/regions-and-frameworks.md`, the T01 task file, and these existing files:
`Modules/Finance/app/Services/LedgerChart.php` (today's generic chart; its keys are the `role`
column of the SYSCOHADA CSV), `Modules/Finance/app/Actions/PostJournalEntry.php`,
`Modules/Finance/app/Actions/ReverseJournalEntry.php`, `Modules/Finance/resources/js/Pages/finance/index.tsx`
(2,096 lines today).

**Areas you may change:** `Modules/Finance`, `app/Contracts/Finance` (additive only),
`resources/js/components/design-system` (additive only, for a missing shared component).
**Do not change:** Delivery, Support, Portal, Strategy, Access, Jurisdictions. Delivery reads Finance
through `app/Contracts/Finance/ProjectExpenses.php` and `BillingLedger.php`: their behaviour must stay
the same (their tests must keep passing).

**Screenshots folder:** `storage/agent-review/t03/`.

---

## Step 1 · Entity on every book record

Migration `Modules/Finance/database/migrations/2026_12_22_000200_add_legal_entity_to_finance.php`:

1. Add `legal_entity_id` (nullable at first) to: `fiscal_periods`, `ledger_accounts`,
   `journal_entries`, `invoices`, `bank_accounts`, `fixed_assets`.
2. Backfill each with the organisation's primary entity (`legal_entities.is_primary = true`).
3. Make the column NOT NULL, add composite FKs
   `(organization_id, legal_entity_id) → legal_entities (organization_id, id)` and an index.
4. `ledger_accounts`: add `role` string(48) nullable, `pack_code` string(32) nullable,
   `class` smallint nullable, `postable` boolean default true, `section` string(32) nullable,
   `display_name` string(200) nullable (an entity's own label; the official name stays in `name`).
   Replace the unique key `(organization_id, code)` with `(organization_id, legal_entity_id, code)`
   and add a partial unique `(organization_id, legal_entity_id, role) WHERE role IS NOT NULL`.
5. `journal_entries`: add `journal_code` string(16) NOT NULL default `general` with CHECK in
   (`sales`, `purchases`, `bank`, `cash`, `general`), and backfill: entries created by invoicing →
   `sales`; supplier bills → `purchases`; entries whose lines touch a cash role (`cash`,
   `petty_cash`) and no sales/purchases → `bank`; others `general`.

Update the models' `$fillable`/casts and every query in Finance so it filters by both
`organization_id` and `legal_entity_id`. The current entity comes from the request
(`?entity=<id>`), defaulting to the primary entity (via the `LegalEntities` contract).

**Check:** `php artisan migrate` on `elcomware`; existing Finance and Delivery tests pass.

## Step 2 · Apply the pack's chart to an entity

Action `Modules/Finance/app/Actions/ApplyChartOfAccounts.php` → `handle(Organization $org, int $entityId)`:

1. Read the entity (contract `LegalEntities`) and its pack accounts (contract `JurisdictionPacks::accounts`).
2. For each pack account, in code order (parents first): find the entity's ledger account with the
   same `role` (when the pack account has a role) or the same `code`.
    - Found → update `code`, `name` (French official name), `category`, `normal_side`, `class`,
      `postable`, `section`, `role`, `pack_code`, `parent_id`. **Keep its id** (journal lines point
      to it, so history stays intact).
    - Not found → create it.
3. Existing entity accounts that match nothing in the pack stay as they are, get `pack_code = null`,
   and are listed in the result as "Accounts outside the chart" for the user to map or deactivate.
4. Idempotent: running it twice changes nothing the second time. Runs in one transaction. Audited.

Run it for every existing entity in an idempotent seeder/command `php artisan finance:apply-chart
{--organization=} {--entity=}`, and call it automatically when an entity is created.

Then change `LedgerChart::account($organizationId, $key)` to find the account **by role** on the
organisation's primary entity (and an optional `$entityId` argument), so existing callers keep working
without edits. `keyFor()` returns the account's `role` when set. Remove the hard-coded codes from the
lookup path (keep the constant only as the list of known roles and their journal types).

**Tests** (`Modules/Finance/tests/Feature/ChartOfAccountsTest.php`):

- After applying, the entity has the 121 SYSCOHADA accounts; `receivable` is `411`, `cash` is `521`,
  `sales` is `706`, `vat_collected` is `4431`.
- An old generic account that had journal lines keeps its id and its lines after being converted.
- Applying twice gives identical rows.
- Two entities of one organisation each get their own chart; organisation B never sees A's accounts.

## Step 3 · Posting rules

Extend `PostJournalEntry` (keep every existing rule):

- Every line's account must belong to the same entity as the entry and be `postable` and active.
  Message: "Choose a detailed account. 41 · Clients et comptes rattachés is a heading; post to 411 or
  one of its sub-accounts."
- `journal_code` required.
- Amounts are compared with `bccomp` on strings, not floats (replace the float maths in this action).
- The entry currency must equal the entity currency (multi-currency comes later).

**Tests:** posting to a header account is refused; posting across entities is refused; an
unbalanced entry is refused with the difference in the message; a closed period is refused.

## Step 4 · Finance becomes a workspace

Split `Modules/Finance/resources/js/Pages/finance/index.tsx` into one component per section under
`Modules/Finance/resources/js/Components/finance/` (no file over ~400 lines) and render them inside
`WorkspaceNav` (Pattern A in `05-screen-patterns.md`). **First move the existing features into the
sections without changing what they do; take screenshots; only then improve them in the next steps.**
Before you start, write in your plan a list of every feature the current page has; every one must
still exist afterwards.

The workspace root has `data-workspace="finance"` and follows the living-workspace rules in
`03-design-system.md` (icon tiles, coloured state chips, compact grid, gentle motion, little text).

Inner sidebar sections, in this order (URL `?section=`):

| Section           | Contents                                                                                                                                                                                                                               |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Overview          | what exists today on the finance dashboard, reorganised as Pattern B: tiles "Cash available", "Clients owe us", "We owe suppliers", "Result this year"; "Needs your attention" (overdue invoices, unbalanced drafts, periods to close) |
| Banking & cash    | existing bank accounts and transactions                                                                                                                                                                                                |
| Sales invoices    | existing invoicing and payments                                                                                                                                                                                                        |
| Journals          | step 6                                                                                                                                                                                                                                 |
| General ledger    | step 7                                                                                                                                                                                                                                 |
| Trial balance     | step 7                                                                                                                                                                                                                                 |
| Chart of accounts | step 5                                                                                                                                                                                                                                 |
| Fixed assets      | existing assets and depreciation                                                                                                                                                                                                       |
| Periods           | step 8                                                                                                                                                                                                                                 |

Switcher at the top of the inner sidebar: the legal entity (name, country). Footer: "Country rules"
link to `/work/{org}/jurisdictions` showing the pack name and whether it is checked.
Header row: entity name · country · currency · period chip ("December 2026 · open") · the section's
primary action.

**Check:** screenshots of every section before improving; every feature in your list still works.

## Step 5 · Chart of accounts screen

- `CollapsibleTree` by class (1 to 8), each row: code · name (display name if set, official name in
  the tooltip) · balance (right-aligned, `f.money`) · "Heading" chip for non-postable · "Not in the
  chart" chip for accounts outside the pack.
- Search by code or name; filter "Only accounts with a balance".
- "Add sub-account" on a row: dialog with code (must start with the parent's code and be longer;
  validated on the server with a plain message), name. Category, side, class and section are copied
  from the parent and cannot be changed.
- Inline rename of the display name. "Deactivate" only when the balance is zero and no draft entry
  uses it (explain why when disabled).
- Notice at the top when the pack is not checked by an accountant (same wording as T01).
- Mobile money: an empty-state hint under class 5 "Add your T-Money or Flooz wallets as sub-accounts
  of 55 · Electronic money."

## Step 6 · Journals

- `DataTable` (server mode): Date · Reference · Description · Journal (Sales, Purchases, Bank, Cash,
  General) · Amount (right) · Status chip (Draft, Posted, Reversed) · Posted by (`PersonAvatar`).
  Filters: journal, period, status, account; search.
- Side panel for an entry: header (reference, status chip, date), lines table (Account "411 · Clients",
  Description, Debit, Credit; totals row), links to the source document (invoice, bank transaction),
  activity. Actions: "Reverse" (confirmation: "A new entry with opposite amounts will be posted on the
  date you choose. The original stays in the journal.").
- "New entry" dialog: date (`DateField`), journal (`Combobox`), description, reference (shown as
  "Assigned when posted"; on posting it is taken from `ReferenceNumbers` with the document type
  `journal_entry` and the journal code as the scope, e.g. `VT-2026-00042`; never typed by hand,
  drafts have no number), lines editor: each line an account
  `Combobox` (search by code or name; only postable accounts), memo, debit, credit. Below the lines
  a live line: "Debits 150 000 · Credits 145 000 · Difference 5 000 F CFA" (difference in danger
  colour until zero). "Post entry" disabled until balanced; "Save as draft" allowed.
- Keep the existing typed entries ("Operating expense", "Buy equipment"…) as quick templates in the
  dialog that pre-fill the lines using roles.

## Step 7 · General ledger and trial balance

**General ledger** (_Grand livre_): pick an account (`Combobox`) and a date range (default: current
fiscal year). Show opening balance, each movement (date, journal, reference, description, debit,
credit, running balance), closing balance. Click a movement → the entry panel. Export CSV.

**Trial balance** (_Balance générale_), "as at" a date (default today) and from the start of the
fiscal year: one row per account with movements, columns: Account · Opening debit · Opening credit ·
Movements debit · Movements credit · Closing debit · Closing credit. Group subtotals by class, grand
totals at the bottom; when total debits ≠ total credits show a clear problem notice (it should never
happen). Toggle "Hide accounts without movements". Export CSV and print layout (Pattern E).

Compute balances in SQL (`SUM` grouped by account with date filters), not by loading every line
into PHP. Amounts as strings; display with `f.money`.

**Tests:** the trial balance of the seeded entity balances; opening + movements = closing for every
account; an entry of entity A never appears in entity B's ledger.

## Step 8 · Periods

- List of fiscal periods (month rows grouped by fiscal year): status chip (Open, Closed), totals
  posted, number of drafts.
- "Close period": checks first and lists problems in words (drafts left, trial balance not balanced);
  closes only when clean. Audited.
- "Reopen period": only `finance.manage` holders, reason required, audited, shown in the period's
  history.
- Creating the next fiscal year's 12 periods from the entity's fiscal year start month.

## Step 9 · Demo data

Make the seeder idempotent and realistic for "Elcomware Studio" (Togo, primary entity, SARL, XOF):
opening capital (101 / 521), a bank account at a local bank as sub-account 5211, a T-Money wallet as a
sub-account of 55 (code 5511), two months of activity: client invoices with VAT at 18% (411 / 706 /
4431), client payments (521 / 411), supplier bills (605 or 638 / 4452 / 401), supplier payments,
salaries (661 / 422, then 422 / 521), bank fees (631 / 521), one equipment purchase (244 / 481) and its
depreciation (681 / 284). No lump-sum "balancing" entries: every amount has a reason a person can
read. All entries balanced; one period closed, the current one open.

## Step 10 · Finish

Screenshots of every Finance section (light, dark, 1440 / 1180 / 390), the new-entry dialog with an
unbalanced and a balanced state, the general ledger, the trial balance. Run all ten checks in
`06-checks-and-report.md` and write the report.

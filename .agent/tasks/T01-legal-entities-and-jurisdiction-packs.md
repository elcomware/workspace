# T01 · Legal entities and jurisdiction packs

**Goal.** An organisation can have several legal entities in different countries. Each entity follows
a jurisdiction pack (accounting framework → zone → country) that holds its chart of accounts, tax
rates and filing obligations as dated data. Start with Togo; create empty, clearly marked packs for
the other ECOWAS countries.

Read first: `.agent/domains/regions-and-frameworks.md` and `.agent/domains/syscohada-core-accounts.csv`.

**Areas you may change:** a new module `Modules/Jurisdictions`, `Modules/Access` (legal entities),
`app/Contracts/Jurisdictions`, `app/Contracts/Access`, `resources/js/components/workspace/staff-navigation.ts`
(add links only), `modules_statuses.json`.
**Do not change:** Delivery, Support, Portal, Strategy (other agents are working there), Finance
(that is task T03).

**Screenshots folder:** `storage/agent-review/t01/` (create it).

---

## Step 1 · Create the Jurisdictions module

Copy the structure of `Modules/Reporting` (it is small). Create:

```
Modules/Jurisdictions/
  module.json                       name "Jurisdictions", alias "jurisdictions",
                                    providers ["Modules\\Jurisdictions\\Providers\\JurisdictionsServiceProvider"]
  composer.json                     name "elcomware/jurisdictions", psr-4 "Modules\\Jurisdictions\\": "app/",
                                    "Modules\\Jurisdictions\\Database\\Seeders\\": "database/seeders/"
  app/Providers/JurisdictionsServiceProvider.php   (copy ReportingServiceProvider, rename)
  app/Providers/RouteServiceProvider.php           (copy, rename)
  routes/web.php
  database/migrations/
  database/seeders/
  resources/js/Pages/jurisdictions/
  resources/css/jurisdictions.css
  tests/Feature/
```

Add `"Jurisdictions": true` to `modules_statuses.json`. Run `composer dump-autoload`.

**Check:** `php artisan module:list` shows Jurisdictions enabled; `vendor/bin/pest --parallel` still passes.

## Step 2 · Pack tables

One migration `Modules/Jurisdictions/database/migrations/2026_12_22_000100_create_jurisdiction_packs.php`.
Packs are **global reference data shared by every organisation**: these four tables have no
`organization_id` (this is the only exception to the multi-tenant rule, and it is intended).

`jurisdiction_packs`

| column      | type                  | notes                                         |
| ----------- | --------------------- | --------------------------------------------- |
| id          | id                    |                                               |
| code        | string(32), unique    | e.g. `SYSCOHADA-2017`, `UEMOA`, `TG`          |
| kind        | string(16)            | CHECK in (`framework`, `zone`, `country`)     |
| parent_code | string(32), nullable  | FK to `jurisdiction_packs.code`               |
| name        | string(120)           | e.g. "Togo"                                   |
| country     | char(2), nullable     | ISO code for country packs                    |
| currency    | char(3), nullable     |                                               |
| framework   | string(32)            | code of the root framework pack               |
| status      | string(16)            | CHECK in (`needs_setup`, `draft`, `verified`) |
| source      | text, nullable        | document title and URL the values come from   |
| verified_by | string(160), nullable | name of the accountant who checked it         |
| verified_at | timestampTz, nullable |                                               |
| timestamps  |                       |                                               |

`jurisdiction_pack_accounts`

| column           | type                              | notes                                                      |
| ---------------- | --------------------------------- | ---------------------------------------------------------- |
| id               | id                                |                                                            |
| pack_code        | string(32)                        | FK to packs.code                                           |
| code             | string(16)                        | account code                                               |
| name_fr, name_en | string(200); name_en nullable     |                                                            |
| class            | smallint                          | 1–9                                                        |
| category         | string(16)                        | CHECK in (`asset`,`liability`,`equity`,`income`,`expense`) |
| normal_side      | string(8)                         | CHECK in (`debit`,`credit`)                                |
| parent_code      | string(16), nullable              |                                                            |
| postable         | boolean                           | false for headers                                          |
| role             | string(48), nullable              | the app's meaning, e.g. `receivable`, `vat_collected`      |
| section          | string(32), nullable              | statement section, e.g. `BS_FIXED`                         |
| effective_from   | date, nullable                    | null = no known start                                      |
| effective_to     | date, nullable                    |                                                            |
| unique           | (pack_code, code, effective_from) |                                                            |

`jurisdiction_tax_rates`: id, pack_code, code string(32) (e.g. `VAT_STANDARD`), name string(120),
kind string(16) CHECK in (`vat`,`withholding`,`income_tax`,`other`), rate decimal(7,4) nullable
(null = needs setup), effective_from date nullable, effective_to date nullable, source text nullable,
timestamps. Unique (pack_code, code, effective_from).

`jurisdiction_filing_obligations`: id, pack_code, code string(48), name string(160), authority
string(120) nullable, frequency string(16) CHECK in (`monthly`,`quarterly`,`yearly`,`event`),
due_rule string(160) nullable (plain text, e.g. "15th of the following month"; null = needs setup),
source text nullable, timestamps.

**Check:** `php artisan migrate` on `elcomware` runs the migration; nothing else changes.

## Step 3 · Seed the packs

Copy `.agent/domains/syscohada-core-accounts.csv` to
`Modules/Jurisdictions/database/seeders/data/syscohada-core-accounts.csv`.

Write `JurisdictionPackSeeder` (idempotent: use `updateOrCreate` on the unique keys) and call it from
the module's database seeder and from the main `DatabaseSeeder` the same way other module seeders are
called. Seed exactly:

| code                       | kind      | parent         | name                                                                    | country | currency                | framework      | status      |
| -------------------------- | --------- | -------------- | ----------------------------------------------------------------------- | ------- | ----------------------- | -------------- | ----------- |
| SYSCOHADA-2017             | framework | —              | SYSCOHADA (revised 2017)                                                | —       | —                       | SYSCOHADA-2017 | draft       |
| UEMOA                      | zone      | SYSCOHADA-2017 | UEMOA (West African Economic and Monetary Union)                        | —       | XOF                     | SYSCOHADA-2017 | draft       |
| TG                         | country   | UEMOA          | Togo                                                                    | TG      | XOF                     | SYSCOHADA-2017 | draft       |
| BJ, CI, SN, GW, BF, ML, NE | country   | UEMOA          | Benin, Côte d'Ivoire, Senegal, Guinea-Bissau, Burkina Faso, Mali, Niger | (code)  | XOF                     | SYSCOHADA-2017 | needs_setup |
| GN                         | country   | SYSCOHADA-2017 | Guinea                                                                  | GN      | GNF                     | SYSCOHADA-2017 | needs_setup |
| IFRS                       | framework | —              | IFRS                                                                    | —       | —                       | IFRS           | needs_setup |
| GH, NG, LR, SL, GM         | country   | IFRS           | Ghana, Nigeria, Liberia, Sierra Leone, The Gambia                       | (code)  | GHS, NGN, LRD, SLE, GMD | IFRS           | needs_setup |
| SNC-CV                     | framework | —              | SNC (Cabo Verde)                                                        | —       | —                       | SNC-CV         | needs_setup |
| CV                         | country   | SNC-CV         | Cabo Verde                                                              | CV      | CVE                     | SNC-CV         | needs_setup |

- Accounts: every CSV row into `jurisdiction_pack_accounts` with `pack_code = 'SYSCOHADA-2017'`,
  `effective_from = null`. `postable` and `class` from the CSV (`"true"`/`"false"` → boolean).
- Tax rates for `TG`: one row `VAT_STANDARD`, name "TVA (taux normal)", kind `vat`, rate `18.0000`,
  source "To be verified by an accountant". **No other rates.**
- Filing obligations for `TG`: one row `VAT_RETURN`, name "Déclaration de TVA", authority "OTR",
  frequency `monthly`, due_rule `null`. **No other obligations.**
- Every `source` for SYSCOHADA: "Acte uniforme OHADA relatif au droit comptable et à l'information
  financière (2017) — to be verified".

**Check:** run the seeder twice; counts do not change (`jurisdiction_packs` = 19 rows,
`jurisdiction_pack_accounts` = 121 rows).

## Step 4 · The Jurisdictions contract

In `app/Contracts/Jurisdictions/` create:

- `PackSummary` (readonly DTO): code, kind, parentCode, name, country, currency, framework, status,
  verified (bool).
- `PackAccount` (readonly DTO): code, nameFr, nameEn, class, category, normalSide, parentCode,
  postable, role, section.
- `TaxRate` (readonly DTO): code, name, kind, rate (string|null), effectiveFrom (string|null).
- `JurisdictionPacks` interface with `#[Bind(NullJurisdictionPacks::class)]`:
    - `countries(): array` (list<PackSummary> of kind `country`, sorted by name)
    - `find(string $code): ?PackSummary`
    - `chain(string $code): array` (list<PackSummary> from the given pack up to its framework)
    - `accounts(string $code): array` (list<PackAccount>: the accounts of every pack in the chain; a
      child pack's account with the same code replaces the parent's)
    - `taxRates(string $code, string $onDate): array` (list<TaxRate> valid on that date, searching the
      chain the same way)
- `NullJurisdictionPacks` returning empty lists / null.

Implement it in `Modules/Jurisdictions/app/Services/Contracts/DatabaseJurisdictionPacks.php` and bind
it in the provider's `$bindings`. Cache `accounts()` and `countries()` with
`Cache::remember('jurisdictions:...', 3600, …)`, cleared by the seeder and by the verify action.

**Tests** (`Modules/Jurisdictions/tests/Feature/JurisdictionPacksTest.php`):

- `accounts('TG')` returns the 121 SYSCOHADA accounts (inherited through UEMOA).
- `taxRates('TG', today)` returns `VAT_STANDARD` 18.0000; `taxRates('BJ', today)` returns none.
- `chain('TG')` is TG → UEMOA → SYSCOHADA-2017.
- The null implementation is used when the module is disabled (bind it manually in the test).

## Step 5 · Legal entities (owned by Access)

Migration in `Modules/Access/database/migrations/2026_12_22_000110_create_legal_entities.php`:

`legal_entities`: id, organization_id (FK), name string(160), legal_form string(16) CHECK in
(`SA`,`SAS`,`SARL`,`SARLU`,`SNC`,`SCS`,`GIE`,`EI`,`OTHER`), country char(2), currency char(3),
pack_code string(32), fiscal_year_start_month smallint default 1 CHECK between 1 and 12,
tax_id string(40) nullable (NIF), registration_number string(60) nullable (RCCM), address
string(300) nullable, is_primary boolean default false, status string(16) CHECK in
(`active`,`archived`) default `active`, timestamps.
Unique `(organization_id, id)`; a partial unique index so an organisation has at most one primary
entity: `CREATE UNIQUE INDEX legal_entities_one_primary ON legal_entities (organization_id) WHERE is_primary`.

In the same migration, **backfill**: for every organisation insert one primary entity with
name = organisation name, legal_form `OTHER`, country = the country of the organisation's first
location or `TG` when it has none, currency = the organisation's currency, pack_code = the country
if a pack with that code exists else `TG`. Use the query builder, not models.

Model `Modules/Access/app/Models/LegalEntity.php`. Permission: add
`'entities.manage' => 'Create and edit legal entities and choose their jurisdiction pack'` to the
`PERMISSIONS` list in `Modules/Access/app/Actions/BootstrapOrganization.php`, give it to the same
roles that have `finance.manage`, and make sure existing organisations receive it (an idempotent
seeder or migration, following how the other permissions are synced).

Actions: `CreateLegalEntity`, `UpdateLegalEntity`, `ArchiveLegalEntity` (cannot archive the primary
entity), `MakePrimaryLegalEntity`. All audited. Country must have a pack
(`JurisdictionPacks::find`); currency defaults to the pack's currency.

Contract `app/Contracts/Access/LegalEntities` (`#[Bind(NullLegalEntities::class)]`) with DTO
`LegalEntitySummary` (id, name, legalForm, country, currency, packCode, fiscalYearStartMonth, taxId,
registrationNumber, isPrimary): `forOrganization(int $organizationId): array`,
`primary(int $organizationId): ?LegalEntitySummary`, `find(int $organizationId, int $id): ?LegalEntitySummary`.
Null implementation returns `[]` / `null`. Implement in Access and bind.

**Tests** (`Modules/Access/tests/Feature/LegalEntitiesTest.php`): backfill created one primary entity
per organisation; only one primary allowed; cannot archive the primary; a user without
`entities.manage` is refused (403); organisation A cannot read or edit organisation B's entities.

## Step 6 · Screens

**Legal entities** — route `GET /work/{organization:slug}/access/entities` in Access, page
`Modules/Access/resources/js/Pages/access/entities.tsx`. Pattern C from `05-screen-patterns.md`:

- Header row: "Legal entities", primary button "Add entity".
- `DataTable`: Name (first column, left-aligned; "Primary" chip after the name) · Country (the country
  name, not the code) · Legal form · Currency · Rules (pack name + a chip
  "Checked by an accountant" or "Not yet checked") · Tax ID.
- Side panel: all fields editable inline; "Make primary"; "Archive" (danger, with a confirmation that
  says what happens).
- "Add entity" dialog: name, country (`Combobox` of `countries()`), legal form (`Combobox`),
  currency (pre-filled from the pack), fiscal year start month, tax ID (label "Tax ID (NIF)"),
  registration number (label "Trade register (RCCM)"), address.
- Empty state is impossible (backfill), but write it anyway.

**Country rules** — route `GET /work/{organization:slug}/jurisdictions` in the Jurisdictions module,
page `Modules/Jurisdictions/resources/js/Pages/jurisdictions/index.tsx`, read-only for everyone with
`finance.manage`, verify action for `access.manage`:

- Left: list of packs grouped Framework / Zone / Country with a status chip
  ("Checked by an accountant", "Not yet checked", "Needs setup").
- Right (side panel for the selected pack): summary (framework, parent, currency, source), then
  sections "Chart of accounts" (`CollapsibleTree` by class: "411 · Clients"), "Tax rates" (table:
  name, rate as a percentage via `f.percent(rate / 100)`, valid from), "Filing obligations".
  Values that are null show "Needs setup".
- An unverified pack shows a calm notice at the top of the panel: "These rules have not been checked
  by an accountant yet. Check them before using them for real filings."
- "Mark as checked" button (only `access.manage`): dialog asks for the accountant's name; sets
  `verified_by`, `verified_at`, status `verified`; audited.

Both pages follow the living-workspace rules in `03-design-system.md`: the legal entities page
uses `data-workspace="direction"`, the country rules page `data-workspace="finance"`; icon tiles
on panel titles and list rows (country, framework, tax), state chips in colour with words, and the
compact grid from `05-screen-patterns.md` (no stretched panels).

**Sidebar**: in `staff-navigation.ts` add under the "Direction" group a link "Legal entities"
(icon `Landmark`) to `work('access', 'entities')`, and under "Settings & tools" a link
"Country rules" (icon `Scale`) to `work('jurisdictions')`. Do not move or rename other links.

**Check:** screenshots of both pages (list, panel open, add dialog), light and dark, 1440 / 1180 / 390.

## Step 7 · Finish

Run all ten checks in `06-checks-and-report.md` and write the report. Include in "Questions and gaps"
anything about legal values you could not fill.

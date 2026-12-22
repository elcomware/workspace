## What I did

Added a Finance Settings register for organization-supplied closing rates. Choose a legal entity explicitly. Its current functional currency supplies the base on a new entry; the chosen quote currency and civil date are part of the immutable entry. A rate means quote units for one unit of that base. A correction appends a version against the exact recorded entry and latest version. It never changes the currency direction or date.

The register is reached from Finance reports, but no report or financial operation consumes these records. They are recorded only: this does not approve, apply, infer, reverse, or automatically fetch a rate.

## Checks

- Test first: the scoped register did not exist. Fresh PostgreSQL and SQLite now both pass the synthetic fixture (1 test, 100 assertions), including exact extremes through the full request and database, roles, tenant and sibling entity isolation, independently recorded reverse direction, multiple dates, explicit unknown accounting year, immutable sources and stale correction rejection.
- Two actual PostgreSQL workers waited on the same entity lock, then attempted to correct the same version. One corrected and one was rejected as stale. The original remained unchanged, with one correction audit event and no journal entries.
- Scoped Pint, PHPStan (zero errors), frontend formatting and combined TypeScript/SSR build passed.

## Screenshots

- reporting-rate-en-1440.png: a Finance Reports link opens the register, which requires explicit entity selection; the maximally precise synthetic amount is stored and shown exactly.
- reporting-rate-history-fr-390.png: both immutable XOF → EUR versions and their sources appear under Taux de change, with one Exercice non enregistré message and no inferred dates.

Exact client asset reporting-rates-CReYATed.js passed actual isolated PostgreSQL and Chromium in EN desktop and FR at 390px without page errors or horizontal overflow. Exact database rates were 999999999999.999999999999 and 0.000000000001, with two metadata audit events and zero missing foreign-key indexes.

## Self-review against the guide

There is no default entity selection, no reverse-direction or nearest-date lookup and no amount conversion. The UI labels its direction explicitly, uses a decimal string to preserve precision, and shows context only for a date with a resolvable entity accounting year. Finance managers and organization-wide Access managers have scoped access. Existing roles and permissions were not changed. Each write rechecks current authority after the scoped locks.

## Data

Two additive tables store immutable direction, dates, sources and exact canonical decimal strings, with tenant/entity/actor foreign keys. Rollback refuses once records exist. There are no seed rates, new approvals, exchange calculations, ledger postings, remittances, or automatic market feeds. All verification rates are synthetic.

## Speed

The register and selected history use bounded pages with composite tenant/entity indexes. Latest versions are queried only for the listed page. The new link does not add a query to the Reports page.

## Questions and gaps

No approval or operational use is connected in this slice. Verify current rate-source policy before any separate approval workflow is designed.

### Recovery revalidation

After the development computer restarted, the recovered standalone UI and French map matched their prior checksums. Fresh build 73824 (TypeScript and SSR) and actual PostgreSQL race/English desktop/French mobile browser checks passed again. Same exact directional values, recorded sources, one concurrent correction and one stale rejection, zero journals, zero missing FK indexes. Fresh combined test suite (including bank comparison) PostgreSQL 6/193 with one intended skip; SQLite 2/122 with five intended PostgreSQL-only skips; scoped PHPStan 0. No actual rates or customer data.

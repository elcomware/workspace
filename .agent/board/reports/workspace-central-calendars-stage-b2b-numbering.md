## What I did

Fiscal reference numbers and Numbering examples now use the date-effective accounting year for the selected entity, including retained fiscal-reset rules without a fiscal-year token. Historical dates that have no confirmed accounting year do not get an invented reference. An explicit entity is never replaced with another entity. The company reporting calendar is not used for accounting references.

The fiscal example is taken at the real next accounting boundary, not at Gregorian January. If the short and next full period start in the same calendar year and have the same fiscal token, both use the same existing fiscal counter. Month/year numbering without a fiscal token is unchanged.

## Checks

- Test first: a confirmed 2027 short year produced a 2026 reference before the fix; the old allocator also accepted an unknown historical date.
- Fresh PostgreSQL and SQLite: 38 tests and 332 assertions each. Includes the existing Numbering, Numbering Adoption, Numbering Screen query budget, Delivery references and Portal/Support suites.
- Actual overlapping PostgreSQL application workers exercised June then July and July then June. Each journal scope used one FY2027 counter, allocated 01 and 02, and did not duplicate or restart.
- Exact English desktop and French phone Chromium previews both show the July boundary and the owning entity, not Gregorian January. No browser errors or horizontal overflow.
- Scoped PHPStan returned 0 errors. Pint, frontend formatting and diff check passed.

## Screenshots

- `numbering-authoritative-en-1440.png`: next fiscal example on 1 July 2027.
- `numbering-authoritative-fr-390.png`: same scoped fiscal reference and date in French.

## Self-review against the guide

The existing project scope and support numbering behavior remain intact. The settings screen shows its example context and does not allocate a number. Attempts to issue an unknown fiscal reference fail before taking a counter.

## Data

No migration, no change to issued references, and no accounting transition write. Fiscal allocation locks the selected entity and then its existing counter; failed caller transactions continue to return the unused number. All fixture years and allocations were synthetic.

## Speed

The existing Numbering Screen budget remains unchanged and passes. Settings examples reuse each entity’s calendar context and its one no-baseline determination. Non-fiscal allocation does not acquire a new fiscal entity lock.

## Questions and gaps

The reviewed payroll date consumers must also use the shared calendar before the Settings proposal can schedule an actual transition.

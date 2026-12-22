## What I did

Settings and Legal entity details now show the same date-effective entity accounting year, including short years. A configured month that has not been confirmed is labelled as such. If no confirmed year covers the current date, the interface does not manufacture a range. Dates after the latest confirmed window can be projected and are labelled separately. The selected entity shows recorded past and future years and the existing read-only transition preview; company reporting remains separate.

## Checks

- Test first reproduced stale Settings/Legal entity dates and a central resolver returning an invalid ISO date ending in year 10000.
- Focused PostgreSQL cross-consumer suite: 14 tests, 485 assertions. Access SQLite: six passed, 169 assertions, one expected PostgreSQL-only skip. Scoped PHPStan, Pint and configured frontend formatting passed.
- ISO boundary regression permits the valid 9999-06-30 end and refuses invalid calendar dates, year zero and a projected year that would end in year 10000.

## Screenshots

- `calendar-readiness-en-1440.png`: the entity’s current July–June dates plus its confirmed past and future dates, a separate unconfirmed October entity, and both future-evidence warnings.
- `entity-current-year-en-1440.png`: the linked Legal entity detail uses the same exact dates, not its legacy January setting.
- `calendar-readiness-fr-390.png`: French read-only preview, with both warnings and no horizontal overflow.

Exact Chromium build assets `calendars-D0WjVSYW.js` and `entities-CYChCtoe.js` against isolated PostgreSQL passed the full browser script with no JavaScript errors, no write request, and no schedule control. The five fixture ranges and legacy month remained unchanged.

## Self-review against the guide

Read-only. The accounting year summaries use one scoped query for the nearest recorded windows per legal entity. The calendar detail uses the existing permission and shows no actor information or raw source records. Existing future periods and reviewed activation evidence are described generically. No schedule control is shown; the screen says scheduling is not available.

## Data

No transition route, migration, schema change, modification to references, or touch to invoice issuance, payments or CLI tooling. There is no new authorization to run financial writes or operate on production data.

## Speed

The list projects at most the previous/current and next confirmed window per entity in one tenant-scoped query. Detailed history is loaded only after opening a single entity. Reading the legal entity page does not materialize legacy fiscal periods or settings.

## Questions and gaps

- Invoice issuance holds an actual entity ID on the invoice, but its reference allocator currently receives no entity. Receipt numbering currently receives no entity even though this recording action is owning-invoice scoped. Correcting those sensitive calls requires a separately permitted change and synthetic multi-entity isolation and race tests; none was attempted here.
- Pay runs, payslips and purchase orders in these paths do not store an owning legal entity. Do not infer one from company default, pay frequency, or a selected entity. Their existing period model is not rewritten by this read-only work.
- `numbering:sync-counters` reads the organization-default rule for source-wide references and may allocate missing references without entity attribution. This is not an authority for per-entity fiscal schedules; any fiscal repair must distinguish records with an explicit owning entity from records without one. The command was not run against actual data and was not modified.
- A future schedule must recheck an exact reviewed preview under the explicit entity lock, freeze any deterministic projected historical years before appending a contiguous short and full year, and reject previously recorded affected dates. Shared fiscal tokens must continue the existing sequence without renumbering history.

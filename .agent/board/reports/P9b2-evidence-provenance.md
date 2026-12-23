# P9b.2 · Annual scorecard evidence provenance

## Delivered

The same P4 authoritative series and exact reducer now produce internal evidence alongside a scorecard value: selected measurement IDs and numeric values, accepted contribution revisions and ratio counts, or the exact key-result check-in. No requery to guess provenance. Latest selects only the winning row, while ratios and compatible totals/averages preserve every contributing row. Missing or incompatible evidence stays unknown. Default preview still omits these internal observations, and capture excludes private notes, reasons and person identifiers.

## Verification

RED: undefined provenance/selected result and capture methods. GREEN: SQLite and PostgreSQL 17 each 7 tests, 166 assertions, including manual correction, accepted ratio revision, KR selection, unknown/crossing windows, unchanged legacy preview and exact capture query count. Full PHPStan, Pint and existing source semantics checked. Independent review and hosted CI required.

## Limits

Internal current-read capture only; not a final immutable publication. A publication must establish snapshot consistency, revalidate scope/authority and pin the exact selected numbers. No new UI or public evidence exposure.

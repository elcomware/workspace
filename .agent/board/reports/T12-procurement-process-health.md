# T12 · Process health: procurement approvals

## What I did

Added Process health next to Procurement in Operations, using actual organisation-specific purchase order approval records. Four compact status counts show pending, approved, rejected and unknown; the twelve oldest pending requests use their original approval creation time, not the order date or mutable requested date. This view does not claim to represent other processes. No duplicated workspace navigation or added mutations.

## Checks

- PostgreSQL and SQLite each passed 3 tests / 55 assertions. Scope, actual chronological ordering, unknown status when the approval directory cannot resolve, no recipient/supplier/amount fields and outside-org exclusion verified.
- 503 synthetic orders use six scoped SELECTs (three 250-row chunks with an approval lookup per chunk), and show the oldest globally across chunks. No data writes; memory bounded to one chunk and twelve displayed rows.
- Owner and org-wide Operations role allowed; ordinary member and unit-only grant denied, outside organisation 404. Menu flag follows the same existing access override.
- Actual desktop English two-click navigation and French phone three-click navigation passed at 390/320, four compact counts, pending record and empty state, no horizontal overflow or JS errors. Visual inspection corrected the French rejected label and shortened pending heading.

## Data and self-review

No migration, new permission, supplier details, external communication, financial transaction or production data. Exact procurement scope and known limitations are disclosed in help tips. Separate Procurement read authorization/status fallback review and broader Process health coverage remain pending; this is not a complete enterprise process-health implementation.

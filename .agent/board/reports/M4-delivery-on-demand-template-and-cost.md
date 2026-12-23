# M4 · Defer unused Delivery list extras

## What I did

Ordinary paginated portfolio rows no longer need the local record-link directory because the authenticated bounded finder serves deliberate searches. Keep real top risks, phase metrics, selected project links and the direct service default. Fetch saved templates only for the authorized Wizard (including the actual empty-value new query) or full/detail screens. Read the unique same-organization project charter's hourly rate from a left join in the existing time-entry read, preserving prior zero-if-absent calculation and positive actual cost. No permissions, finance math, schema or page size changed.

## Checks

- Red: ordinary route returned a separate populated delivery template query; portfolio cost test showed the missing charter join.
- Green SQLite and real PostgreSQL: 6 tests passed, 247 assertions each.
- Scoped PHPStan: 0 errors; scoped Pint applied.
- Actual Chromium EN desktop Wizard at empty new query loads genuine template; selected Settings lists template and local selected risk link opens the correct anchor; EN and FR ordinary/detail and remote finder workflow passed.
- Independent reviewer approved same-organization unique join, role guard, actual consumers and unchanged detail behavior.

Exact hosted CI and matched integrated HTTP rerun still required.

## Screenshots

Synthetic actual browser ordinary portfolio, selected detail, authorized Wizard with actual template and local/remote finder. No design changes in this query slice.

## Self-review against the guide

Existing shared shell, UI controls and API role restrictions reused. No new cache, external requests or record mutations. Empty extras reflect an explicit list-only projection with no consumers; direct and detail API retain legacy fields.

## Data

No migrations or seeders. Isolated synthetic positive charter/timesheet/expense tests and template; no owner records.

## Speed

After prior 10k candidate (`7d62fd1788419697befd9a61e69c6b50dae2540a`), actual ordinary Delivery 33 SQL, 20-client p95 298.698 ms, body 12,975 decoded bytes. Three direct candidate removals are asserted by SQL-family tests; verify 30 queries in the exact matched route rather than assuming. Affected visible metrics unchanged.

## Questions and gaps

Final integrated performance, 10-minute soak and staging runtime verification remain open.

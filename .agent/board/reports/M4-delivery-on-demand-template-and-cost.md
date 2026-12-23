# M4 · Defer unused Delivery list extras

## What I did

Ordinary paginated portfolio rows no longer need the local record-link directory because the authenticated bounded finder serves deliberate searches. Keep real top risks, phase metrics, selected project links and the direct service default. Fetch saved templates only for the authorized Wizard (including the actual empty-value new query) or full/detail screens. Read the unique same-organization project charter's hourly rate from a left join in the existing time-entry read, preserving prior zero-if-absent calculation and positive actual cost. No permissions, finance math, schema or page size changed.

## Checks

- Red: ordinary route returned a separate populated delivery template query; portfolio cost test showed the missing charter join.
- Green SQLite and real PostgreSQL: 6 tests passed, 247 assertions each.
- Scoped PHPStan: 0 errors; scoped Pint applied.
- Actual Chromium EN desktop Wizard at empty new query loads genuine template; selected Settings lists template and local selected risk link opens the correct anchor; EN and FR ordinary/detail and remote finder workflow passed.
- Independent reviewer approved same-organization unique join, role guard, actual consumers and unchanged detail behavior.

Exact implementation head `b0f48e31e8de0ff603cdd5f695c0a0b973f0c418` hosted run 51277389554 succeeded. Matched integrated HTTP rerun completed below; report-only final head requires its own hosted checks.

## Screenshots

Synthetic actual browser ordinary portfolio, selected detail, authorized Wizard with actual template and local/remote finder. No design changes in this query slice.

## Self-review against the guide

Existing shared shell, UI controls and API role restrictions reused. No new cache, external requests or record mutations. Empty extras reflect an explicit list-only projection with no consumers; direct and detail API retain legacy fields.

## Data

No migrations or seeders. Isolated synthetic positive charter/timesheet/expense tests and template; no owner records.

## Speed

After prior 10k candidate (`7d62fd1788419697befd9a61e69c6b50dae2540a`), actual ordinary Delivery 33 SQL, 20-client p95 298.698 ms, body 12,975 decoded bytes. Three direct removals verified at 30 SQL on all three tiers. Affected visible metrics unchanged.

## Questions and gaps

The 10k Sales p95 exceeded the 500 ms diagnostic target at concurrency 20 in this run; Sales needs additional optimization/repeat measurement. Mixed 10-minute soak, broader route budgets and actual staging runtime verification remain open.

## Exact integrated matched measurement

Clean archive of implementation head above, client and SSR production build, manifest SHA256 `3f4b0e07cadab9e7d3dcc11820bb66af3ba5d079d0a48c9c60bb0aef9d4ad727`. Isolated synthetic PostgreSQL and Redis over TLS, HTTPS, OPcache observed. Five routes × three concurrency levels × 100 requests × three dataset sizes = all 4,500 timed requests succeeded; 1,350 warmup requests also succeeded. p95 milliseconds and SQL p95, warm transfer, 1/5/20 concurrent clients respectively. The 100-sample groups are diagnostic, not a production SLA.

| Scale | Route          | p95 ms (1 / 5 / 20)         | SQL p95 |
| ----: | -------------- | --------------------------- | ------: |
|    25 | delivery       | 73.098 / 89.725 / 311.665   |      30 |
|    25 | sales          | 97.533 / 100.519 / 319.984  |      28 |
|    25 | finance        | 82.902 / 85.150 / 221.718   |      19 |
|    25 | finance-report | 54.619 / 72.017 / 180.346   |      12 |
|    25 | my-work        | 62.868 / 73.879 / 209.218   |      19 |
|   500 | delivery       | 76.651 / 90.207 / 258.037   |      30 |
|   500 | sales          | 89.613 / 98.871 / 292.401   |      28 |
|   500 | finance        | 59.747 / 75.457 / 223.646   |      19 |
|   500 | finance-report | 46.783 / 55.773 / 163.035   |      12 |
|   500 | my-work        | 56.843 / 69.909 / 188.398   |      17 |
| 10000 | delivery       | 87.056 / 103.056 / 301.008  |      30 |
| 10000 | sales          | 171.505 / 185.314 / 553.072 |      28 |
| 10000 | finance        | 77.963 / 84.292 / 206.491   |      19 |
| 10000 | finance-report | 56.755 / 69.033 / 220.586   |      12 |
| 10000 | my-work        | 57.690 / 74.530 / 210.549   |      17 |

# M4 · Measured isolated PostgreSQL and Redis warm workload

## Environment and boundaries

The exact tracked source was archived from PR #176 head `91192b6ea9d7e309d50938a7efb666a977708481` (verified CI run [51169623960](https://github.com/elcomware/workspace/actions/runs/51169623960), merged as `b979eb2214ff5b36472048d3e982c6244b0a32e4`). Locked vendor dependencies and production assets were copied into that isolated snapshot; #176 changes PHP only. PHP 8.4.28, PostgreSQL 17.12, real local authenticated Redis via locked Predis, new disposable database and storage, synthetic demo seed. Redis and storage namespaces are distinct per run. The existing freshcheck database forces array cache and was not changed or bypassed; a **separate** performance database, role, ports, storage and explicit test-only guard were used. After seeding, PostgreSQL connections in the measurement runner are read-only. No provider delivery or real records.

One PHP process per GET, authenticated as the synthetic seeded director. This is concurrent **HTTP kernel** work: no webserver/TLS/HTTP transport, separate CLI process boot included only in wall time, not kernel time. No synthetic concurrent writes or real users. Per route, 30 warmups then 100 measurements each at 1, 5 and 20 concurrent PHP processes. All 90 warmups and 900 measured samples returned HTTP 200. Measurements are local constrained cloud hardware; distinguish results from production.

| Route          | Concurrency | Measured requests | Failures | SQL min/max | Kernel p95 ms | CLI wall p95 ms | Max payload bytes |
| -------------- | ----------: | ----------------: | -------: | ----------: | ------------: | --------------: | ----------------: |
| Dashboard      |           1 |               100 |        0 |       50/50 |        182.17 |          593.80 |            214730 |
| Dashboard      |           5 |               100 |        0 |       50/50 |        142.73 |          393.70 |            214730 |
| Dashboard      |          20 |               100 |        0 |       50/50 |        448.42 |         1379.18 |            214730 |
| Finance chart  |           1 |               100 |        0 |       24/24 |        108.29 |          572.06 |            233792 |
| Finance chart  |           5 |               100 |        0 |       24/24 |        293.69 |          663.96 |            233792 |
| Finance chart  |          20 |               100 |        0 |       24/24 |        419.70 |         1383.78 |            233792 |
| Finance health |           1 |               100 |        0 |       41/41 |        182.79 |          548.34 |            212783 |
| Finance health |           5 |               100 |        0 |       41/41 |        184.62 |          570.12 |            212783 |
| Finance health |          20 |               100 |        0 |       41/41 |        536.80 |         1392.54 |            212783 |

## Interpretation

- Dashboard warm SQL count is 50 and Finance health is 41. These remain above the 30-query ordinary-list target; the chart is 24 warm (31 cold), which meets the warm query target.
- 20-way wall p95 exceeds 1.3 seconds, even though kernel p95 remains below 500 ms for Dashboard/chart and below 1 second for the complex health view. Neither local CLI wall time nor kernel time is a substitute for staging HTTP p95. Peak measured PHP allocation delta was stable at 6,291,456 bytes across these exact samples; not a memory-leak or 10-minute soak claim.
- A separate exploratory run used the same three routes while source was edited; those numbers are not used in this exact-source table.
- Next: profile Dashboard and Health repeated reads; quantify valid real HTTP and browser navigation with separate synthetic sessions, Redis tenant/cache invalidation and queued work, larger fixture growth, 10-minute soak, and staging hardware. No release gate is closed based on this subset.

## Reproduce

Use a temporary `/tmp/workspace-perf-source-XXXXXX` exact tracked archive, locked dependencies and production frontend assets. No .env or cached production config. Supply local non-root PostgreSQL and Redis binaries, PHP and Python 3 in PATH; use `PG_SHARE_DIR` if required by extracted PostgreSQL. Execute:

```sh
WORKSPACE_DISPOSABLE_PERF=1 bash scripts/agent/run-workspace-redis-probe.sh /tmp/workspace-perf-source-XXXXXX
```

The script starts and owns its newly created local PostgreSQL cluster and password-protected Redis instance, with dedicated temporary storage and random per-run credentials. It refuses other source directories or existing configuration files, requires explicit opt-in, never flushes an external cache, and stops/removes only its own temporary runtime. Port 55441 and port 56389 must be free. Use `--smoke` for a short guard/warmup rehearsal; the full run is required for the table above. Output contains only aggregate measures, never bindings or financial/user data. The durable wrapper uses the original measured algorithm plus stricter guard checks and isolated Python imports.

The final durable wrapper passed a separate smoke rehearsal: two warmups and two measured GETs per route, six measured total, zero failures, 50/24/41 queries respectively. Each response also verifies its actual resolved component and Finance section/report view, rather than accepting a 200 from a fallback route. The smoke uses the same exact source snapshot. Negative checks rejected missing opt-in and the non-isolated development checkout before creating a cluster. Python is invoked in isolated mode to avoid sibling scripts shadowing standard-library modules.

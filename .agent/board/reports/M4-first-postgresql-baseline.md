# M4 · First measured PostgreSQL baseline

## Scope and environment

Exact application source: `801cfc89903b3d256c68632b36f20a6731054473` (before documentation-only plan merge). PHP 8.4.28; PostgreSQL 17.12; seeded disposable `elcomware_freshcheck`; production-built Inertia assets. Fresh migration and seeding completed; `db:index-audit` returned missing foreign-key indexes: 0. No real provider calls, data or financial posting. Each sample is a separate Laravel HTTP kernel invocation, authenticated as a seeded test director, read-only PostgreSQL session, no network transport. The freshcheck guard forces array cache and file sessions: these are cold application-cache samples, not Redis warm-load results. Three samples per path; medians are descriptive, not p95 or production latency.

## Results

168 requests across 56 route/query combinations: 135 returned 200; 30 returned 500 because Finance GET takes a row lock prohibited by the read-only probe; three security settings requests returned 423 (password confirmation required). The 45 successful route combinations include 26 exceeding the ordinary-list 30-query target, although some are complex pages. The highest query counts are integration desk 55, dashboard 53, strategy 52 and sales contacts 51. On dashboard the dictionary payload is 162,808 bytes and media slots 21,907 bytes of 201,580 total. On strategy the total payload is 342,665 bytes. Treat measurements as baseline evidence, not pass/fail of all routes or UI performance.

| Path                                                   | HTTP | SQL queries (max) | Median kernel ms | Bytes (max) |
| ------------------------------------------------------ | ---- | ----------------- | ---------------- | ----------- |
| `/dashboard`                                           | 200  | 53                | 104.36           | 201580      |
| `/dashboard?view=mine`                                 | 200  | 17                | 63.10            | 191175      |
| `/dashboard?view=notebook`                             | 200  | 11                | 42.91            | 186741      |
| `/work`                                                | 200  | 12                | 41.85            | 185974      |
| `/media`                                               | 200  | 41                | 105.65           | 240584      |
| `/settings/profile`                                    | 200  | 11                | 38.10            | 186178      |
| `/settings/security`                                   | 423  | —                 | —                | —           |
| `/settings/appearance`                                 | 200  | 11                | 44.07            | 194393      |
| `/work/elcomware-studio/integrations?view=ecosystem`   | 200  | 55                | 102.68           | 192946      |
| `/work/elcomware-studio/communications`                | 200  | 32                | 67.61            | 193108      |
| `/work/elcomware-studio/strategy`                      | 200  | 52                | 140.33           | 342665      |
| `/work/elcomware-studio/strategy?view=units`           | 200  | 52                | 148.04           | 342673      |
| `/work/elcomware-studio/reporting`                     | 200  | 33                | 77.21            | 187741      |
| `/work/elcomware-studio/marketing`                     | 200  | 25                | 71.51            | 189236      |
| `/work/elcomware-studio/publishing`                    | 200  | 20                | 83.82            | 233877      |
| `/work/elcomware-studio/publishing?view=pages`         | 200  | 28                | 84.70            | 248272      |
| `/work/elcomware-studio/catalogue`                     | 200  | 23                | 77.90            | 223566      |
| `/work/elcomware-studio/sales`                         | 200  | 48                | 113.74           | 203643      |
| `/work/elcomware-studio/sales?view=contacts`           | 200  | 51                | 112.14           | 198499      |
| `/work/elcomware-studio/sales?view=proposals`          | 200  | 48                | 152.45           | 203658      |
| `/work/elcomware-studio/delivery`                      | 200  | 47                | 137.97           | 195892      |
| `/work/elcomware-studio/portal`                        | 200  | 31                | 66.39            | 188135      |
| `/work/elcomware-studio/support`                       | 200  | 29                | 64.30            | 187696      |
| `/work/elcomware-studio/operations`                    | 200  | 39                | 82.93            | 187472      |
| `/work/elcomware-studio/operations/process-health`     | 200  | 18                | 67.05            | 186726      |
| `/work/elcomware-studio/finance`                       | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=invoices`      | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=banking`       | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=journals`      | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=ledger`        | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=trial-balance` | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=chart`         | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=assets`        | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=periods`       | 500  | —                 | —                | —           |
| `/work/elcomware-studio/finance?section=reports`       | 500  | —                 | —                | —           |
| `/work/elcomware-studio/people`                        | 200  | 38                | 79.87            | 191985      |
| `/work/elcomware-studio/people?view=organisation`      | 200  | 38                | 94.70            | 192003      |
| `/work/elcomware-studio/people?view=hiring`            | 200  | 38                | 78.70            | 191997      |
| `/work/elcomware-studio/people?view=roles`             | 200  | 38                | 89.29            | 191996      |
| `/work/elcomware-studio/people?view=onboarding`        | 200  | 38                | 78.50            | 192001      |
| `/work/elcomware-studio/people?view=leave`             | 200  | 38                | 107.49           | 191996      |
| `/work/elcomware-studio/people?view=team`              | 200  | 38                | 85.73            | 191995      |
| `/work/elcomware-studio/payroll`                       | 200  | 26                | 82.75            | 188980      |
| `/work/elcomware-studio/performance`                   | 200  | 26                | 86.62            | 196791      |
| `/work/elcomware-studio/people?view=careers`           | 200  | 38                | 112.51           | 191998      |
| `/work/elcomware-studio/documents`                     | 200  | 38                | 105.12           | 194260      |
| `/work/elcomware-studio/publishing?view=menus`         | 200  | 28                | 104.16           | 232166      |
| `/work/elcomware-studio/publishing?view=locales`       | 200  | 27                | 106.31           | 197718      |
| `/work/elcomware-studio/access/controls`               | 200  | 21                | 56.32            | 186894      |
| `/work/elcomware-studio/access/review-calendar`        | 200  | 25                | 55.05            | 186895      |
| `/work/elcomware-studio/access`                        | 200  | 44                | 118.94           | 209413      |
| `/work/elcomware-studio/access?tab=access`             | 200  | 44                | 90.68            | 209424      |
| `/work/elcomware-studio/access?tab=permissions`        | 200  | 44                | 88.61            | 209429      |
| `/work/elcomware-studio/integrations`                  | 200  | 55                | 88.22            | 192931      |
| `/work/elcomware-studio/access/numbering`              | 200  | 26                | 57.32            | 195724      |
| `/work/elcomware-studio/jurisdictions`                 | 200  | 29                | 68.93            | 219899      |

## Findings and next acceptance

- Prioritize repeated translation transfer; preserve locale and asset-version invalidation and verify actual Inertia navigation. Profile public media slots and people directories before changing scope.
- Finance GET invokes `FinanceEntities::prepare` which calls `LegalEntityDirectory::lock` with SELECT FOR UPDATE even on a seeded entity. The probe intentionally fails rather than relax its read-only guard. The 500 is an instrumentation result, not a claim that ordinary Finance navigation is broken. Assess the read/initialization separation safely; do not touch restricted invoice posting paths.
- Security settings need a legitimately password-confirmed session in a separate controlled browser test.
- Remaining: actual PostgreSQL+Redis isolated staging runtime; cold/warm and concurrency measurements, larger fixtures, real HTTP/browser timings, route-level payload and query improvements, safe cache invalidation and asynchronous job checks. Do not remove the freshcheck guard to force Redis.

## Reproduce

The probe is intended exclusively for a seeded, loopback PostgreSQL disposable database and explicitly refuses other database names or unexpected cache/mail/queue configuration. Use PHP and the exact source tree with locked dependencies and compiled assets. Set `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_DATABASE=elcomware_freshcheck`, `DB_HOST=127.0.0.1`, the isolated database port and credentials, `APP_KEY`, `DB_URL=`, `CACHE_STORE=array`, `SESSION_DRIVER=file`, `MAIL_MAILER=array`, and `QUEUE_CONNECTION=sync`. Execute `php scripts/agent/measure-workspace-read.php "$PWD" /dashboard inertia en` for a single route (three equivalent invocations for the reported median). Do not use real credentials or store them in the repository. Output contains only aggregate timings, query counts, response lengths and prop names, never values or SQL bindings.

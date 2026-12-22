# T14 · Group Publishing revision reads by page

## What I did

Group the existing ordered revision rows once by page, then read only each page's rows. The shared Publishing content contract keeps every page, locale, draft and published value, global revision order and tenant restriction. Marketing still lists articles only.

## Checks

- Baseline semantic fixture passed before the optimization; PostgreSQL and SQLite then passed 4 tests / 71 assertions including the Publishing workflow. Scoped PHPStan and Pint passed.
- The fixture interleaves page and locale revisions, checks live value precedence, out-of-order draft revisions, language fallback, body/summary, latest date, empty page and tenant isolation.
- Actual disposable PostgreSQL Chromium opened Marketing with its three seeded article choices and no JS errors.

## Speed

Seven warm calls to MarketingDashboardData per variant, same seeded PostgreSQL instance and payload digest per scale, seven SQL calls each. Added pages have two locales and eight revisions per locale.

| Added pages | Before median | After median |  Payload |
| ----------- | ------------: | -----------: | -------: |
| 0           |       7.45 ms |      6.09 ms |  2,326 B |
| 80          |     228.56 ms |     56.65 ms |  4,674 B |
| 400         |   5,614.90 ms |    152.65 ms | 14,264 B |

At 400 pages the byte-identical payload was SHA-256 45f7ecd49569949a218c0d808cfb967b11e1b885ca85bb1e26a83d8c738cc374. This is a synthetic measurement, not an SLA. No timing threshold added to CI.

## Data and self-review

No migrations, writes, cache, API changes or reduced data scope. All test records synthetic. The query still loads the underlying versions once; no claim that other Publishing/Marketing queries are complete.

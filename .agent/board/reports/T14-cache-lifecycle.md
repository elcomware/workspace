# T14 · Cache keys and transaction lifecycle

## What I did

Namespaced previously unscoped people and media keys by organisation and the public-site organisation mapping by configured slug. Cache invalidation now runs after commit using captured keys; data read within a transaction bypasses the shared cache so an uncommitted update cannot poison it. Existing jurisdiction caches already have global names and commit-time invalidation; transactional reads now bypass those caches and the transient chain memo. Translation cache remains content-hash versioned. The public-site ID is normalised to an integer because Redis can return numeric values as strings.

## Cache inventory

- `org:{id}:people-directory`: core PeopleDirectory, 600 seconds. Membership save/delete and user update/delete invalidate affected organisation keys after commit.
- `org:{id}:media-slots:v3`: Media SlotDirectory, 3,600 seconds. Slot assignment/release and public copy publication/withdrawal invalidate the organisation after commit.
- `global:public-site-organization:{slug}`: core PublicSiteSlots, 600 seconds. Organisation save/delete invalidates old/new captured slug keys after commit. Changing the configured slug selects a different key.
- `global:jurisdictions:countries` and `global:jurisdictions:accounts:{code}`: Jurisdictions, 3,600 seconds. The existing seeder and verification action flush after commit. Country/account readers bypass the shared cache during transactions. The chain memo belongs to the existing transient contract instance, not a persistent cache.
- `global:workspace-translations:{locale}:{hash}`: core WorkspaceTranslations, 86,400 seconds. File content hash selects a new key immediately when copy changes; prior versions expire naturally.

No cache contains balances, payroll totals, permission decisions, or whole signed-in responses.

## Checks

Five lifecycle tests cover tenant separation, warm people directory zero SQL queries, commit/rollback and cold-cache transactions, public-site slug change and deletion, actual media slot assignment/release, global jurisdiction reference refresh, and translation hash changes. Existing Finance and Jurisdictions query-budget tests now run committed SQLite in-memory requests (instead of inside an enclosing test transaction); their original query ceilings stayed unchanged. The test fixture asserts SQLite `:memory:` before migrating; no existing migration changed. Full local Pest: 284 passed, 3,739 assertions, one skipped. TypeScript passed; 540 formatted files and 367 linted, no warnings; PHPStan zero errors; Pint passed; module isolation zero references; token audit `TOTAL {}`. Earlier query-budget failures from uncommitted test transactions were resolved by the real-commit fixtures, not by changing thresholds. The redundant test Artisan return type warning was resolved using the actual integer exit code; all checks were rerun.

## Screenshots and browser

Backend-only changes. Actual PostgreSQL and Redis 8.0.2 scratch probe independently verified cached people and media keys, bypass of uncommitted values, rollback preservation, commit invalidation and next-read refresh, and the configured site slug mapping. Freshcheck correctly defaults to array cache; the probe switched only its isolated process after verifying the disposable database, dedicated loopback Redis port and two private key prefixes. Passed all 14 checks. The prior app-wide Chromium route crawl is preserved separately; this is the cache lifecycle, not a new UI redesign.

## Self-review

Capture affected old/new tenant or slug keys before commit. A rollback neither invalidates a valid shared key nor writes uncommitted values. Existing jurisdiction and translation cache owners stay intact. No new cache of financial totals, long-lived user context, changed access rules, or production config alteration.

## Data

Disposable SQLite/PostgreSQL/Redis and synthetic labels only. No real database, real cache, or legal/accounting values changed.

## Speed

Warm people-directory hit asserted zero SQL statements. Existing Finance and Jurisdictions query budgets pass in real committed-request test setup without relaxing their thresholds. No claim about production latency.

## Questions and gaps

Continue per-workspace/main-list query budgets, default list indexes, queue work and broader production verification. Concurrent cache-fill/write race behaviour at high production traffic remains a separate load-testing concern.

# M4 · Questionnaire foreign-key index audit and native pre-staging evidence

## Finding

An actual clean checksummed release build of merged `84c1b1385f5977106f6d4a931fbbc0d69bbb43b8` (tree `c6859d5006291fdf27fdf1dda644d4d1989dd0ea`) passed locked dependency checks and packaged the production frontend and SSR assets. In a disposable loopback native database, PostgreSQL `db:index-audit` found eight missing foreign-key index prefixes on questionnaire reassignment and moderation records. This is a release blocker; the hosted CI did not run that audit.

## What I did

Add migration `2026_12_29_000040_index_questionnaire_revision_foreign_keys.php` with six tenant-prefixed reassignment indexes for template version, from/to employee/membership and actor; two composite moderation indexes for exact launch/template and target scope. These cover the exact referencing columns and support bounded scoped lookup and parent FK operations. No existing migration or lock file changed, no record rewritten, no new cache.

## Checks

| Check                                            | Native isolated exact candidate / local correction                                             | Result                                                          |
| ------------------------------------------------ | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------- |
| Archive, clean checkout, offline isolated caches | `build-release SOURCE 84c1b...`                                                                | checksum release and manifest OK; locked Composer/npm unchanged |
| Native PG audit before fix                       | `php artisan db:index-audit`                                                                   | `Missing foreign-key indexes: 8`                                |
| After local additive migration                   | disposable PostgreSQL 17 `elcomware_freshcheck`                                                | `Missing foreign-key indexes: 0`                                |
| Targeted migration down and up                   | same disposable DB only                                                                        | `0 → 8 → 0`                                                     |
| Existing SQLite moderation regression            | `php vendor/bin/pest tests/Feature/Workspace/Strategy/QuestionnaireModerationSnapshotTest.php` | 1 passed, 77 assertions                                         |
| PHPStan / Pint                                   | whole repository                                                                               | errors 0 / passed                                               |

## Actual native rehearsal — exact earlier artifact, independent runtime checks

Debian snapshot binaries nginx 1.26.3, PHP-FPM 8.4.29, PostgreSQL 17.12, Redis 8.0.2, no sudo or external deployment. The local sandbox refuses Unix sockets; use loopback TCP FastCGI and PostgreSQL for this limited test (not an assertion that final native socket permissions work). Both nginx and FPM config syntax passed. Generated isolated TLS certificate, PG `sslmode=verify-full` with certificate SAN, Redis TLS only with authentication; exact guard passed before and after config cache. Routes and assets booted over HTTPS verified against the temporary certificate: `/up`, `/en/`, `/fr/`, `/login`, `/portal`, `/build/manifest.json` all 200; `/register` and arbitrary PHP path 404. Real Redis queue dispatched a synthetic closure and a separate worker completed it (`ready ran`). Scheduler lists personal-todos materialization. Native runtime smoke continued independently after **recording** index audit failure; final rehearsal exit 1 and no release acceptance. No real mail, provider call, or actual user data. Full systemd/Unix socket roles, public routing, real SMTP, multi-process persistence/rollback, container build and final exact candidate remain outstanding.

## Data and release gate

All DBs newly created, loopback, secret keys ephemeral; no user's records or live host touched. Migration correction must pass independent review and exact green CI, then rerun native audit on current candidate and continue with the separate container rehearsal. No performance/production ready claim from the corrected index count alone.

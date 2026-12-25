# C6 · Database-only exact release eligibility

## What I did

Added `EligibleDigitalReleases::findDatabaseMetadata(organizationId, releaseId)` with a null default and Media implementation. It reuses the exact private release, rights, consent, latest clean scan, directory, object-key shape and immutable fingerprint checks, but deliberately performs no object-store operation. This is separate from `find`, which still checks physical existence/size, and `verifyStoredBytes`, which retains the existing full bounded asset and rights-evidence byte verification. Current metadata is never proof that physical bytes are available or verified, nor a download authorization. The new method is an internal prerequisite for short database transactions, not a public endpoint.

## Checks

- TDD red: actual approved release and storage manager forbidden during database transaction; old method missing, 1 test / 2 assertions before failure.
- Actual isolated SQLite Media/Catalogue/Portal suite against initial candidate: 25 tests / 289 assertions passed with ephemeral synthetic application key (initial invocation lacked key for two unrelated authenticated requests; corrected environment and rerun).
- Actual PostgreSQL 17.12, exact #449 integrated dependencies, Media DB-only change: 29 tests / 316 assertions passed, including same-byte preparation, existing physical finder and full verifier behavior.
- Changed PHP Pint passed. Whole final exact hosted CI required. No real provider or object store used; synthetic private local fake storage only.

The new test forbids every storage disk manager call inside the DB-only transaction and checks exact actual approved metadata, foreign scope, rights revocation, latest infected scan, renewed clean scan, and release withdrawal. When the real synthetic file is removed, metadata still describes the approved version but the ordinary physical finder and full byte verifier both return unavailable. This proves the intended distinction, not availability.

## Screenshots

Not applicable. Internal neutral Media read contract, no user-facing code or new route.

## Self-review against the guide

One shared eligibility implementation with explicit separate entry points; existing callers retain their original physical availability behavior. No duplicate byte readers and no cross-module model dependencies. Caller must independently authorize seller/order scope and use appropriate current grant/byte proof. Null remains default where Media is absent.

## Data

No migrations, lockfiles, workflow changes, source object path exposure, live storage or configuration changes. All files/data were disposable synthetic fixtures.

## Speed

No storage manager call in the new database-only path, including network-backed exists, size or streams. Same bounded exact DB eligibility queries. Actual full byte readiness remains outside database transactions and delivery rechecks separately.

## Questions and gaps

C6 trusted queued stored-byte readiness and Portal active grant witness will consume the new DB-only metadata method; neither can infer physical bytes from it. The actual file verifier must run outside DB transactions with bounded freshness and fresh exact metadata/rights checks. No real checkout or download enabled by this slice.

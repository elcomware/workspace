# C4b.3a · Immutable entitlement issue foundation

## What I did

- Added neutral Finance settlement and Catalogue reviewed access-window contracts. Both return unavailable by default; neither infers approval from current invoice state, advertised price or the age of an order.
- Portal resolves a canonical accepted digital line, its consumed verified-buyer intent, exact immutable fulfilment, current settlement and separate C5 authority under the organization transaction. The grant pins the invoice/evidence, original verified-full instant, reviewed access-window version, exact accepted commercial snapshot and buyer.
- Added immutable persisted grants with tenant-composite line and consumed-intent foreign keys, one initial generation per line, history-retaining user deletion and guarded rollback. Exact replay returns the existing grant only while its pinned evidence and authority remain current.
- No HTTP route, public download, generator job, payment, email or production activation. Local access-manager lifecycle and reservation persistence belong to the next slice.

## Checks

| Check                       | Command / observed result                                                                                                                              |
| --------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| SQLite targeted             | `vendor/bin/pest tests/Feature/Workspace/Portal/CommerceEntitlementIssuanceTest.php --compact`: 5 passed, 53 assertions on combined candidate cbcb17a. |
| PostgreSQL 17.12 synthetic  | Grant and canonical digital acceptance tests on original base: 8 passed, 115 assertions.                                                               |
| Whole PHPStan               | Original grant source: passed, zero errors.                                                                                                            |
| Whole Pint                  | `vendor/bin/pint --test` on combined candidate: result passed.                                                                                         |
| Module boundaries           | `php scripts/agent/xmod.php`: 0 refs.                                                                                                                  |
| TypeScript / frontend / CSS | No frontend source changed; complete hosted gate pending.                                                                                              |
| Media storage               | No storage configuration change; complete hosted gate pending.                                                                                         |
| Fresh schema                | Isolated PostgreSQL database elcomware_freshcheck (UTF8) and synthetic fixtures only.                                                                  |
| Index audit                 | `php artisan db:index-audit` on isolated PostgreSQL 17.12: Missing foreign-key indexes: 0.                                                             |
| Existing owner database     | Not attempted; no access or migration to owner development or production data.                                                                         |

The focused tests verify default unavailability, mismatched evidence and unknown/active holds, exact issue/replay, changed revision, expiry, release withdrawal, deletion retention and same-tenant wrong-line/intent FK rejection. Payment and reviewed-window authority are synthetic explicit test bindings only.

## Screenshots

None. Backend authority and history only; no screen changed.

## Self-review against the guide

Module dependencies are neutral contracts. No visible UI terms, routes or new translated interfaces. The issuance result is not download authority. The actual stored release bytes need independent queued verification before delivery; missing, partial, disputed or reversed settlement must return no authoritative evidence. Existing unreviewed windows remain unavailable.

## Data

One additive Portal migration. No seeder changed. A disabled or missing prerequisite module is unavailable, not silently an active partial commerce install; enabling such a stack requires reviewed prerequisite provisioning and migration. Nonempty grant history blocks down migration. No owner data was read or changed.

## Speed

Exact tenant/order/line/intent indexes support bounded single-order resolution and unique initial grant. One organization-scoped transaction serializes issuance, with no remote provider or file-byte reads while locked. No new cache or jobs. No page query-count claim (no new page).

## Questions and gaps

Finance must implement durable exact full settlement authority (actual receipt/capture/allocation history, not paid status); Catalogue must pin a reviewed versioned access window into a newly approved commercial snapshot. No implicit lifetime or retroactive rewriting of earlier acceptance. Local hold, release, revoke and generation reservation remain separate append-only lifecycle work. No live payment, buyer notification or delivery is ready from this slice alone. Whole hosted integration must be green prior to merge.

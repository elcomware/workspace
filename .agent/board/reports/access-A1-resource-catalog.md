# A1 — Canonical resource permission foundation

## Scope

First registered resources are staff roles and role assignments. The new canonical catalog distinguishes actual registered operations from convenience grants; same-resource `manage` covers existing CRUD operations and `*` covers explicit registered operations only, without replacing domain restrictions. The same candidate set feeds normal scoped permission resolution and locked global permission witnesses. Unknown canonical actions, wildcard requirements and wrong scopes are denied. Legacy two-part permissions retain their deliberately temporary compatibility behavior until their route families migrate.

An additive permission catalog migration backfills concrete permissions only for existing role administrators; no membership or assignment is created, no wildcard automatically granted, and unit scope is unchanged. New organization bootstrap creates the same catalog and exact primitive grants. Role action route/policy projection, individual grants, delegated grant authority and approved visual workspace are later slices; this first slice does not claim universal route enforcement.

## Initial route inventory

Ran Laravel route:list JSON on the final local LMS source under testing configuration. 680 runtime routes, 674 named; 507 organization-scoped work routes; 61 portal-prefixed routes. Access audit covers 20 modules. Full resource/audience/action map and actual per-route acceptance are scheduled in .agent/tasks/access-resource-permissions.md; a route count is not authorization evidence.

## Verification

- New pure catalog tests failed before implementation (missing class), now 2 tests/15 assertions.
- New scoped feature test failed on missing wildcard resolution and owner bootstrap, then passed. Isolated SQLite access feature tests 2/16, broader initial access tests 8/94; idempotent historic backfill retains original role assignment count and grants no wildcard or unrelated role access.
- Isolated PostgreSQL 7 tests, 82 assertions, zero missing FK indexes; PHPStan zero errors. Full gate to be recorded separately. No real data, outbound email, provider call or deployment.
- Full local SQLite 1,034 passed / 23,813 assertions / 140 PostgreSQL-only skipped / zero failures. Approved 16-design acceptance table added after the owner confirmed the mockups. UI work and comprehensive route migration remain subsequent slices.

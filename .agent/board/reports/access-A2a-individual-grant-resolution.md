# A2a — Individual scoped permission foundation

Adds tenant-scoped individual permission history, with explicit organization, unit or team scope; permission and member, granting/revoking membership, optional expiry, required reason and auditable revocation fields. Composite FKs and appropriate indexes; PostgreSQL checks require at most one scope, a valid window and complete revocation metadata. No grants are created by migration.

Resolver combines existing roles and current direct registered permissions in one query, respects exact tenant/member/window and active team membership, and never treats direct grants as legacy global permissions. Transactional global witness can lock actual valid direct grants if no role supplied the requirement. Team scope is opt-in on the shared contract, with optional matched unit and original team membership dates. No automatic department hierarchy. Team role assignment extension and authorized grant/revoke actions remain next slices; the raw table is not a public write API.

New test red (table absent) then green, explicit global and exact unit/team, wrong scope, team membership ended, revoked/expired state, one resolver query, actual global witness, no create authority from view. Initial 8 focused SQLite tests/92 assertions, updated dedicated test 1/13; PostgreSQL 8/92 before adding the extra unit/query-count checks, zero missing foreign-key indexes; PHPStan zero errors. Full-suite verification to follow. No real records or external calls.

- Full local SQLite 1,035 passed / 23,826 assertions / 140 PostgreSQL-only skips, no failures. Dedicated one-query test passed.

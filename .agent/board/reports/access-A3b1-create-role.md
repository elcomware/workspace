# A3b1 — Canonical role creation

## Delivery

Role creation is a real action in the dedicated Access directory, not a link to Settings. The compact EN/FR native modal supports a human-readable title and editable generated code, with validation and disabled duplicate submission. Separate `access.roles.create` authority controls the action. The server rechecks a locked current global permission witness and validates the normalized inputs inside the transaction; duplicate codes are rejected. A new role has no permissions or assignments by default; request-supplied permission data is not used. The actual selected role opens after creation, while the old Settings route remains compatible.

## Verification

Red test demonstrated missing capability; targeted SQLite 2 tests/112 assertions, final PostgreSQL 3/216 including independent existing approval flow, index audit 0. Real synthetic browser owner created an empty role, opened the result, read-only user had no create control; four English/French desktop/phone, light/dark cases verified, no page errors or viewport overflow. PHPStan 0, full Pint and VP, TypeScript, SSR build, token and module gates passed. Final whole SQLite 1046 passed, 24,308 assertions, 140 skipped.

## Remaining

Strict canonical permission edits with delegation limits, immutable/self-role protection, stale version detection, and team/client account and assignment lifecycle remain separate work. Existing legacy sync action has not been treated as canonical editing. No production data, migration, lockfile or deployment changes.

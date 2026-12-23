# T05b · Internal supplier evidence corrections (stage 2)

## What I did

Append immutable correction requests and independent decisions for an exact original liability evidence root. Preserve all previous assertions, require a matching current head and revision, support explicit withdrawal and re-attestation after a rejected request, and authorize the current actor after locking. A reversal invalidates replacement of the original evidence; withdrawal remains possible. No financial posting or current payable reader.

## Checks

- Independent isolated PostgreSQL: 4 tests, 69 assertions; SQLite: 4 tests, 14 assertions (unsupported evidence operations fail closed). Integrated focused PostgreSQL 3/61 and SQLite 3/6; no missing foreign-key indexes, scoped production PHPStan and Pint pass.
- Actual two-client PostgreSQL lock waits: reverse/propose and reverse/confirm fail with evidence unavailable; concurrent duplicate proposal fails on changed head; duplicate review fails already-reviewed; revoked waiting reviewer fails authorization. Exact row counts verified. Both incompatible repeatable-read proposal and confirmation rejected. Five races and two repeatable-read checks passed.
- Exact independently reviewed patch SHA-256 `e8a8da1c7491a6563df7ff3c7f3983d1cf54a31cf52f2abb1f5b023fe532ba5d`; all five source Git blobs match.
- Exact source `2a7017c6025fe685efad22233d239f4474e76fbf`: [hosted CI 51318913465](https://github.com/elcomware/workspace/actions/runs/51318913465), all steps successful including fresh PostgreSQL.

## Screenshots

None. Internal service with no routes or UI.

## Self-review against the guide

Distinct reviewer from proposer and prior confirmed author, tenant/entity/root consistency with composite constraints, append-only evidence and exact head validation. Tests verify same-tenant different real root, unauthorized actors, rollback on audit failure and revoked permission. No verified supplier, due-date authenticity, remaining payable amount, cash forecast or settlement claim.

## Data

Additive migration only; disposable synthetic test records. No production data or ledger mutation. The service is intentionally PostgreSQL-only.

## Speed

Indexed exact-head/root queries and row locks; no unbounded history load added to public routes. No claim of production workload timing.

## Questions and gaps

Generic counterparty accounts and purchase approvals are not a governed supplier master or independent source-document evidence. A separate verified identity/document policy and reviewed record mechanism are required. Settlement allocation and payable balance remain blocked on those authoritative facts and a separately reviewed release slice.

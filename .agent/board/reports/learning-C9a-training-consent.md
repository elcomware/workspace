# C9a.1 — Exact authenticated self-paced training consent

## Result

A typed neutral, Learning-owned private consent is the first structural step for actual self-service course checkout. It binds the current email-verified external buyer, separately fingerprinted named participant, exact reviewed training purchase policy and canonical price/terms, offering, curriculum release, duration, capacity configuration and expiry. Verified self-paced current offerings only. Existing staff cannot manufacture an external buyer consent. Quote digest is server-derived; explicit acceptance checks the exact digest against current policy under organization and buyer/offer locks. Idempotent same active quote, bounded active preview creation, current buyer identity and expiration checks. Only fingerprints are stored for participant identity, not raw participant emails, and the private DTO cannot be serialized or logged by ordinary JSON/debug projection. Accepted consent is auditable without exposing proof secrets.

This is a real commercial consent, not an order, seat reservation, invoice, payment, course access or live checkout. No new HTTP route is published. Subsequent Sales/seat origin, Finance purpose-specific preflight and sandbox confirmation gates are specified in the companion task plan. Existing verified digital orders and staff fixed-request learning flows remain unchanged.

## Evidence

- PostgreSQL test red because the typed consent foundation did not exist. Now actual reviewed training purchase fixture verifies exact snapshot, stale/wrong digest, authentication and staff/other buyer rejection, invalid participant, duplicate preview and acceptance, changed verified email, expiry and changed policy; no new sales order, capacity hold or learning grant.
- Exact representable minor units from existing neutral contract, PostgreSQL composite FK and index audit zero. Fresh PostgreSQL 43 passed, 2,066 assertions.
- Full SQLite 1,028 passed, 23,481 assertions, 127 skipped (new exact commerce consent test deliberately PostgreSQL-only). PHPStan/Pint/VP/module isolation passed. No workflow/lockfile changes, no provider I/O or deployment.

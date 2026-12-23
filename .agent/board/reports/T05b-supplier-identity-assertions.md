# T05b · Internal supplier identity assertion history (stage 3a)

## What I did

Add an internal Operations assertion and independent review history for an exact organization/legal-entity/generic-counterparty scope. Append-only revisions and decisions with exact head CAS, reviewed re-attestation after rejection and terminal withdrawal. Existing Operations management proposes and Finance management independently reviews under the provisional internal authority. Generic counterparty identity and opaque source references remain assertions, not verified master data.

## Checks

- Isolated red/green: missing service initially failed; final PostgreSQL 5 tests / 104 assertions, SQLite 5 / 17. Independent reviewer repeated SQLite 1 / 3 fail-closed; reviewed exact source and raw concurrency evidence.
- Integrated PostgreSQL focused 4 / 96, SQLite 2 / 6; foreign-key index audit zero, cross-module reference audit zero from isolation, scoped source PHPStan and Pint pass.
- Actual PostgreSQL two-process waits: competing first and next proposals, duplicate review, revoked reviewer and revoked proposer. Exact exceptions and retained row counts verified; two repeatable-read inputs rejected.
- Exact patch SHA-256 `eef68de96dac59a1c17ca586a3c94dff2decc02ded37ec800b0cb03aa47f6996`, all five source Git blobs matched.
- Exact source `dd5013c26fa1c066130e7d37eb61c65761885efb`: [hosted CI 51322493610](https://github.com/elcomware/workspace/actions/runs/51322493610), every step successful.

## Screenshots

None. Internal service only; no routes or public/current directory.

## Self-review against the guide

Tenant/entity/counterparty scope, independent current actor, exact revision and indexed lock order; audit rollback and privacy tested. No cross-module model import or ledger/posting mutation. Existing access-management override is preserved, with proposer/reviewer and previous confirmed author separated.

## Data

Additive Operations migration, synthetic fixtures only. No actual supplier, document, payable balance, settlement or production financial records.

## Speed

Indexed exact-head queries and bounded row locking, no changes to hot application routes.

## Questions and gaps

Actual supplier verification remains gated by owner-approved authoritative identity and documentary-source rules, real reviewed records and a separately verified private Media version/retention/access contract where necessary. No historic assertion is a verified supplier master or authorization to settle/post. No payable-balance or forecast claim.

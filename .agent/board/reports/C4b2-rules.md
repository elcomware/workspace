# C4b.2 · Pure lifecycle rules

## What I did

Implemented only immutable UTC window math, independent local hold value transitions and terminal revocation, and a pure one-use request/worker phase decision table. Added a precise authority and verification plan in `.agent/tasks/commerce-entitlement-lifecycle.md`. No order, payment, buyer, grant, quota record, route, activation, receipt, file, generator or external side effect. `WindowOpen` and reservation candidates are explicitly not permissions. Approved commercial anchor and exact capability limits, actual C1b accepted digital line, C3b durable settlement/hold authority and C5 policy must precede issuing any grant. C4c actual access/download remains later.

## Checks

| Check                  | Real result                                                                                                                                                                      |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Test-first             | Existing Pest executable on isolated pure test, four expected missing-class errors before implementation.                                                                        |
| Final pure tests       | Exact isolated source at base 49ebf6fd, PHP 8.4.29, shared read-only Pest executable with temporary path-specific autoloader and no test configuration: 4 passed, 58 assertions. |
| Pure max-level PHPStan | Six new value files, standalone configuration and isolated source autoloader: 0 errors. Project-wide config remains hosted.                                                      |
| Markdown formatting    | Two explicit files formatted from installed dependency checkout. Running vp in the fresh worktree could not resolve `@inertiajs/vite`; no local full npm gate claimed.           |
| Pint                   | Touched source/tests passed.                                                                                                                                                     |
| Whole CI               | Pending exact hosted run; no duplicated heavy dependencies, no database or frontend changes.                                                                                     |

Covers UTC conversion, DST, exact start/end and subsecond boundary, strict invalid duration, explicit non-expiring terms, independent hold set and idempotent hold/release, terminal revoke, no time extension on hold, same/different exact request and payload, completion/ambiguity/no-output worker transition legality. The test uses local synthetic hold identities and time values only, not simulated financial, grant or buyer IDs. No generator or payment assertion from pure logic.

## Screenshots

None. Pure backend value rules, no screen.

## Self-review against the guide

Immutable local facts, no source or payment authority. The caller must resolve actual identity, settlement, capability, currently active holds and monotonic generation under the intended lock. Pure phase legality is never evidence of generation completion or failure; uncertain remains unavailable to ordinary worker transitions. No cross-module concrete references or dependencies.

## Data

No schema, records, seeders, production data or deployment. Persisted entitlement and consumption state deliberately deferred.

## Speed

O(number of actual active hold keys) pure list calculation; constant-size time and attempt decision table. No DB or file reads. Future source query, lifecycle bounds and transaction concurrency are specified in the design and not claimed as implemented.

## Questions and gaps

Wait for actual C1b accepted digital line and Finance current full verified settlement/evidence and hold/adjustment authority before grant writes. Explicit approved duration anchor and terms, actual product generator/features, ownership and recovery policy required; no automatic reinstatement or fresh charge on ambiguous attempt. Dedicated real PostgreSQL concurrency/upgrade and browser workflow tests apply only when authoritative persistence and routes are built.

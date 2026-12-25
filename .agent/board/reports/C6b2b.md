# C6b2b · One-shot committed internal hosted dispatcher

## What I did

Added `DispatchHostedCheckout` internal worker boundary. It requires top-level PostgreSQL and the independent default-off sandbox-only gate, obtains exactly one fresh durably committed claim and immediately rechecks its exact persisted reservation/claim/preflight, current locked buyer, known-zero unchanged hold revision, collectible reviewed Finance and clearing mapping, current digital v2/file-byte proof, existing lookup-key witness and exact selected provider context. No new permit or dispatch is issued by the recheck. It then calls the single adapter create method only outside all database transactions. The adapter must still match pinned context; its returned session is stored by the existing protected HTTPS/encrypted identity vault. The caller gets only an internal locator, not a public URL or payment authority.

On missing/stale/changed proof, ambiguous adapter failure, malformed result or storage failure, keep the durable attempt held/uncertain; never retry the non-idempotent create POST or switch to another provider. If the database is unavailable when marking uncertain, the existing durable dispatching claim still prevents a new create. Provider exception details, token, URL and customer information are not logged by this worker. No public endpoint, callback assertion, client-supplied amount, redirect, actual merchant activation, payment or entitlement.

## Checks

Recovered exact combined #456 candidate `ef60eb650880b10eebce0ea798c32520f413b55c` (merged main `9cde1d2096b69ecd0ee8f3c6ca197e3f6467a456`, identical tree), actual isolated PostgreSQL 17.12/PHP 8.4.27 with a3 and b2 task source: 8 tests / 169 assertions passed, missing FK indexes 0. The three dispatcher cases use only local fake adapters:

- Actual accepted v2 digital file, actual reviewed posted Finance/window and actual synthetic stored-byte readiness. Fake create observes transaction level 0 and an independent PostgreSQL backend reads the exact committed claim, release-readiness preflight and dispatching state. Exactly one fake create, protected stored session, repeated and nested requests do not call transport.
- Ambiguous fake provider failure holds the one claim as uncertain, no session/payment, no retry.
- Selected provider context changes between committed claim and pre-call recheck: held, no create. No call to confirm or notification in this slice.

The first exact hosted run 51742864528 failed only PHPStan: two repeated strict transaction-level comparisons were statically narrowed to zero across an intervening transaction. The correction retains the real second runtime check through shared `CheckoutDatabaseBoundary::outsideTransaction()`; no analysis suppression. Targeted PHPStan for both workers and helper subsequently passed, zero errors. Changed PHP formatting passed. Exact hosted CI required; no local whole-suite claim. The tests were drafted before implementation; executor reset prevented a separate verified b2 red run, so no red result is claimed. All actual provider I/O is prohibited in these tests; fake responses only and no HTTP requests sent.

## Screenshots

Not applicable: internal worker only. No public or staff UI, route, redirect or actual provider account.

## Self-review against the guide

Shared neutral provider contract, exact existing domain authority and protected vault. No duplicated provider-specific transport, amount conversion, storage byte hash or checkout business record. Recheck does not extend an expired preparation or override a newer hold. External I/O happens only after a fresh committed current permit; state remains nonsettled. No secret/log/raw URL, client fields or provider callback claim used to authorize work.

## Data

No new migrations or live records in this slice. Uses existing exact claim, preflight, readiness, protected session and key-witness tables. No workflow, lockfile, production configuration, owner DB or live provider changed. Sandbox-only independent dispatch gate remains disabled by default; no external/public entry point. An existing uncertain or dispatching claim must be independently reconciled before any future replacement.

## Speed

Short bounded exact indexed checks before I/O, no storage byte stream within transaction, no blocking provider call while holding database locks. Repeated calls cheap-deny after durable claim, no blind retry or second provider request. Future queue orchestration will provide bounded scheduling and operational monitoring.

## Questions and gaps

Actual authoritative provider confirmation and durable completed observation must be implemented separately, using the pinned stored identity and exact amount/currency/merchant context, never a browser/callback assertion. Verified provider completion is not bank payout, Finance settlement or entitlement. Only independently verified capture can be considered by Finance, with explicit actual versus observed timing; ambiguous dates/policy boundaries held. No real provider request, callback, public checkout or activation performed here.

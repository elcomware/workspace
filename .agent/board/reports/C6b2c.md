# C6b2c · Authoritative pinned confirmation and durable provider capture observation

## What I did

Added provider-neutral `CheckoutConfirmation`, explicit authoritative `HostedCheckout::confirmEvidence`, and default-null `VerifiedProviderCaptures::find/lock` scoped proof contract. The existing PayDunya adapter uses its same exact verified HTTP confirm response checks (merchant credentials/mode/hash, token, opaque order reference, currency, amount and known status). It now returns checked facts for a full invoice capture; it deliberately reports no independent provider capture ID or timestamp where the documented result does not establish either. Existing status-only API delegates once to the same checked read, not a second HTTP call. No provider-specific accounting type introduced.

The internal confirmation worker is separately disabled by default under `WORKSPACE_CHECKOUT_CONFIRMATION_ENABLED`, initially sandbox-only. It accepts only an exact protected stored session/reservation, reads encrypted external identity plus lookup-key witness, exact durable claim/preflight and opaque request; never reads a hosted URL or accepts browser/callback status, current default provider, amount or identity. It uses only `forProvider(pinnedProvider)` outside a DB transaction and independently verifies the returned identity/reference/amount/currency. Pending, failed, cancelled, wrong, incomplete and unavailable results create no capture. Completed exact evidence is recorded once in a short organization transaction after re-resolving the immutable same stored attempt. No current buyer access check is used to erase actual funds evidence; later identity changes must restrict delivery, not delete money evidence.

Added immutable completed-only `hosted_checkout_capture_observations` (migration 000241), scoped exact reservation/claim/preflight/session/invoice FKs, unique reservation/session and globally unique domain-separated keyed opaque capture identity. No raw external token, hosted URL or provider payload. Uses explicit `possibleCaptureFrom` (claim time), `observedAt` (server-observed authoritative result), nullable `providerCapturedAt` and timing basis `provider_captured` or `verified_observed`; no fabricated capture time. A provider-supplied actual UTC time must be canonical and inside the possible interval. Later Finance must independently resolve a reviewed policy covering the possible capture interval and an unambiguous open accounting date when no exact provider time exists. The real Finance neutral proof reader verifies the current immutable exact tuple/amount/time and exposes only redacted in-process DTO; caller-owned PG lock uses organization first. Repeated completed observation returns existing exact proof, no duplicate capture or new create. A narrow default-null neutral completion scheduler is invoked only for a newly committed verified observation, after transaction commit and both explicit Finance capture/automatic-finalize gates. The finalizer may explicitly suppress scheduling when it itself confirms; scheduling failure leaves actual funds evidence durable for recovery. Separate settlement, payout and entitlement remain distinct.

## Checks

Actual isolated synthetic PostgreSQL 17.12, PHP 8.4.27 on exact #456 integration candidate `ef60eb650880b10eebce0ea798c32520f413b55c` plus exact #459 readiness/dispatcher source and corrected transaction-boundary helper. Initial actual confirmation + PayDunya HTTP-fake adapter 16 tests / 186 assertions passed. Expanded actual confirmation, adapter, vault and claim regression suite 41 tests / 885 assertions passed, zero missing FK indexes. Exact #463 integration candidate `d3534243d839c6baad9f58060181d6859516429c` (merged main `f2b25af6b232130ded2e8a9d3f5bb9bbd5ade295`, identical tree) with confirmation-only task: full readiness, dispatcher, claim, reservation, vault, confirmation and adapter PG 56/56, 1,201 assertions, index audit zero. Final after-commit seam PG 3/3, 125 assertions, index audit zero. Targeted and whole PHPStan passed, zero errors; module isolation `0 refs`. Changed PHP Pint passed. Full final hosted CI still required.

- Actual synthetic digital v2 accepted file, actual posted/reviewed Finance, actual file-byte readiness, one fake create and protected stored session, changed verified buyer email, pinned authoritative fake completed read, one durable observation and exact neutral lookup/lock. Repeated confirmation no duplicate provider read; buyer deletion retains immutable observation. No payment or allocation.
- Pending result, wrong amount, wrong merchant, invalid future capture time all blocked without completed observation. Actual authoritative UTC time is preserved when supplied by a fake provider; absent timestamp is explicitly observed-only. Immutable update/delete, duplicate source and populated rollback are denied.
- Actual distinct PostgreSQL backend sessions perform two safe fake confirm reads for the same exact capture; one observation and one audit event. First verified funds proof survives later operational gate disable, no second create or payment.
- Actual PayDunya test adapter HTTP requests are faked and exact verified response facts checked; no real provider network, credentials, account, owner payment or production data.

## Screenshots

Not applicable: internal observation and neutral reader, no public route, callback, redirect, paid UI or actual account.

## Self-review against the guide

Provider-neutral contracts, exact pinned attempt rather than present-day default, no extra provider call from the status API. Completed observation is durable provider-funds evidence, not posted revenue, payout, invoice payment, statutory accounting or grant. Exact provider time is optional, never inferred. Record actual evidence even if access was revoked after charge; Finance and entitlement each perform independent authorized checks. No raw token, merchant secret or customer data in logs/DTO serialization. No user-provided assertion, no automatic retry of create, no new public path.

## Data

Additive migration 000241; no existing claim or session rewriting, no fake historical backfill. One immutable completed source per scoped session/reservation and provider capture digest. Rollback refuses populated observations. Global keyed lookup witness still prevents configuration-only key replacement; future explicitly reviewed key rotation must preserve capture-identity uniqueness and existing observation history. No workflow, lockfile, owner data or live credential change.

## Speed

Bounded exact indexed reads; no external confirm under database transaction. Duplicate completed proof avoids another provider read. Concurrent in-flight authoritative reads can both safely observe the same GET result, but one durable observation wins. Future queue orchestration should coalesce and rate-limit callbacks/returns; no blind create POST retry. No storage or provider payload in general queries.

## Questions and gaps

No live/sandbox provider request, public route, callback trust, accounting settlement or entitlement writer here. Finance capture posting consumes the neutral durable proof and checks exact cleared receivable/policy/time coverage, independent from later payout/refund/dispute; Portal checks current authorized grant/access window. Unknown capture timing that spans a date/policy boundary remains a verified funds observation for reconciliation. Actual merchant configuration and controlled sandbox test still require owner approval. No live activation.

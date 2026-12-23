# P8d4f — Explicit queued personal calendar creation

## What I did

Added an explicit confirmed current-generation owner request to queue creation of one app-created Google calendar. The dedicated database queue and ready provision row commit atomically. The worker receives an opaque provision ID, checks activation and current membership, verified exact subject/client/generation/token and capability, commits a one-shot dispatch claim, then makes the single static fake-provider tested request outside locks. Confirmed receipt requires the valid provider destination receipt; ambiguous outcomes require review and never auto-retry or silently adopt/create another calendar.

## Checks

- Red: missing explicit provisioning route and committed dispatch authorization.
- SQLite and PostgreSQL 17: five tests, 91 assertions each. Real database queue, atomic rollback, explicit same-version requeue after disabled pre-claim consumption, expired/stale grant, one verified fake POST outside transaction, after-claim token replacement refusal, revoked/late response, ambiguous no retry; owner status preserves review-needed even after expiry, disable, or disconnect.
- Existing d4e tests remained green on both databases: 3 tests, 105 assertions each.
- Scoped PHPStan 0 errors, Pint passed. Independent security review approved one-shot design.
- Hosted CI pending.

## Screenshots

No user-visible provisioning screen or live provider activation in this backend slice.

## Self-review against guide

No caller-supplied destination or token. Per-call fence is repeated just before dispatch; no network under locks. Neither disabled nor uncertain work is automatically replayed. The feature is off by default and no real provider was contacted.

## Data and speed

No new schema. Atomic existing database queue/provision records; scoped bounded exact grant lookup. No automatic expiry refresh during the irreversible creation flow.

## Questions and gaps

Explicit consent/provision/share UI and provider-fake browser rehearsal, user-visible review and reauthorization recovery, service-side credential redaction and staging switch/worker deployment all remain required. No actual calendar sync readiness claim.

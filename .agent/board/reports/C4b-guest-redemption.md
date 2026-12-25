# C4b — Guest credential redemption

## Scope

Internal, default-off new-customer registration after the exact seller mailbox proof and explicit current reviewed account consent. Existing accounts use normal authentication; no existing credential or verification changes. A successful new account remains signed out, has no staff membership, project access, account mapping, order, payment, or entitlement. No routes, real email, or live signup enabled.

## Evidence

- Synthetic SQLite guest challenge and registration suite: 11 tests, 160 assertions.
- Synthetic PostgreSQL 17 guest challenge and registration suite: 11 tests, 160 assertions, including a fresh request after expiry cleanup.
- Scoped PHPStan: zero errors. Pint formatting checked.
- Covers missing configuration/proof/consent, weak password, preserved existing account, missing exact unique index, losing insert savepoint, replay, retained history after synthetic account deletion, expiration and bounded cleanup.
- Hosted whole-repository gate pending on review branch after prerequisite integration.

## Operations

Configuration names only: `WORKSPACE_COMMERCE_GUEST_REGISTRATION` (default false), `WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_VERSION` (no default), `WORKSPACE_COMMERCE_GUEST_SENSITIVE_RETENTION_MINUTES` (0–1440, default 0). Existing verification remains disabled by default. The reviewed consent version must be supplied by the operator; this slice does not invent consent text.

The internal `workspace:clear-expired-guest-proof` command clears at most 100 expired transient proof rows per execution, returns count only, retains immutable historical witnesses, and does not delete users or send notifications. No automatic live schedule. Populated challenge history blocks schema rollback. Public entry, CSRF, session secret transport, credential form, consent text and normal authentication handoff remain separate, reviewed launch gates.

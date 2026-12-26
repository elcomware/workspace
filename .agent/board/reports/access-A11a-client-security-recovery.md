# Access A11a — Recipient-owned client recovery and scoped security history

## Outcome

The Client accounts inspector has an attached Security tab, separately gated from identity/relationship, Projects, Orders and Learning. Verified external clients can receive a password reset request from a staff member with explicit client account view, security view and reset-request grants. The normal encrypted queued password-broker workflow delivers only to the recipient's current verified email, does not set passwords or change memberships/entitlements, and revalidates the current actor, association and external identity at delivery. Audit history is only projected for authorized audit viewers, with current tenant, user, allowed event types, actor, date and reason. No reset token, credential, other tenant affiliation or session identifiers are exposed.

## Verification

SQLite full 1,070 passed, 25,255 assertions, 140 skipped (1,210 total). PostgreSQL focused client register, client security and permission tests 5/196; FK index audit zero. The local test verifies permission loss, unverified recipient, foreign and staff account denial, explicit raw email prohibition, correct recipient notification, historical audit, unchanged password and unchanged project access. PHPStan zero, Pint, TS, SSR and browser build, VP format 1,591/lint 626, translation 7,509 EN/FR, module boundaries and token scan passed. Real Chromium owner on English desktop and French dark phone: actual reset request modal, array-mail delivery and audit request/sent events, no overflow or page error. Actual test records synthetic only.

## Scope and compatibility

Existing account-self session management is already available under Settings/Sessions with database sessions (production/staging preflight requires database storage). Tenant administrators must not terminate a person's global sessions for unrelated organizations; staff membership suspension and client resource restrictions remain distinct. This change is additive and does not alter identity or session semantics. No production, live email or payment. Hosted checks and preview synchronization are separate.

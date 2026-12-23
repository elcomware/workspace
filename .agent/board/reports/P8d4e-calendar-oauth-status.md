# P8d4e — Explicit personal calendar OAuth and safe status

## What I did

Added owner-only, default-disabled consent start, one-time session-bound provider callback, safe status and explicit local disconnect. Callback verifies current membership, persisted exact state/session/organization, generation and client binding immediately before each provider exchange and before final grant commit. No provider account identity, secret, access token, calendar ID or raw provider error is returned. Completion redirects only to the persisted workspace's calendar.

## Checks

- Red: missing consent/status entrypoint; later actual red showed Laravel storing the credential-bearing query in session previous URL.
- Green: SQLite and PostgreSQL 17, three tests and 105 assertions on each using fake provider transport. Disabled default, ordinary owner consent, foreign/session/replay/duplicate/array/issuer denial, session previous URL scrub, forged stale Inertia version, mid-exchange disable, explicit local disconnect while off.
- Scoped PHPStan zero errors, Pint passed.
- Independent security review identified and re-reviewed callback query retention, Inertia response reflection, current-claim fence and disabled disconnect; exact corrected source approved.
- Hosted CI pending.

## Screenshots

No user interface or real provider connection activated in this internal HTTP slice.

## Self-review against guide

Callback middleware scrubs query on unwind before the session saves it; no intended redirect or URL reflection. No raw provider exception reporting. Owner can remove retained local credentials even when disabled. Disconnect is local only; never deletes remote calendars or events.

## Data and speed

No new schema. Uses existing indexed exact one-time attempt and scoped connection; no network while a database transaction is held. Rate limited consent and callback.

## Questions and gaps

Default remains disabled. Ingress/proxy/PHP/APM credential redaction, HTTPS secure Lax session, separate OAuth client and config/worker reload require real staging verification. Explicit provisioning/share UI and fake-provider browser rehearsal remain separate. No claim Google sync is production-ready.

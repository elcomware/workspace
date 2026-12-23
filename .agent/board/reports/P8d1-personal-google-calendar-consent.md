# P8d1 — Personal Google Calendar consent foundation

## Delivered

Separate organization/member credentials and generation, distinct OAuth client configuration from organization Drive, narrow app-created-calendar scope, one-time state bound to the current verified workspace user and browser session, PKCE S256, encrypted verifier and credentials, exact granted scope checks and verified stable Google account identity through the direct OAuth backchannel UserInfo resource. This links a permission grant to an independently authenticated workspace user; no ID token is interpreted and no Google login is provided. Disconnect clears local credentials and invalidates in-flight grants without deleting provider resources.

## Verification

- Test-first missing-service RED; actual SQLite and disposable PostgreSQL 17 each 7 tests and 105 assertions, including existing Drive regression. Fake HTTP only. Tests cover separate scopes/client, member and organization isolation, encrypted credentials, replay and wrong browser, newer attempt/disconnect invalidation, excess permission rejection.
- Whole PHPStan zero; touched Pint passed.
- References: [Calendar scopes](https://developers.google.com/workspace/calendar/api/auth), [server OAuth](https://developers.google.com/identity/protocols/oauth2/web-server), [UserInfo](https://developers.google.com/identity/openid-connect/reference#userinfo).

## Remaining

No HTTP callback or user-facing Connect action in this slice; configured credentials and separately authorized live consent must be verified before enabling any external action. Calendar creation, event mapping, outbound outbox and reconciliation, refresh/retry/conflict/disconnect semantics, and browser and staging checks remain. No Google requests were made outside fake tests.

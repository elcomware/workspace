# Access A9g — independent client digital purchase access detail

## What I did

- Introduced `access.client_purchases.view` and resource-local manage/wildcard definitions. Migrated prior concrete Access administrators to view only; no automatic alias grants.
- Added scoped, paginated digital purchase metadata from the exact consumed verified intent and accepted digital Sales snapshot; titles/references withheld when identities do not match. The current generation-one grant must match exact buyer/order/line/intent/digest and pinned commercial terms. Shared restriction history is batched and bounded.
- Exposed only local entitlement states: not issued, window open, held, expired, revoked, not started, unavailable. Window open is explicitly not payment or delivery authorization. No download link, private files, provider evidence or financial values returned.
- Added attached Orders inspector with short HelpTip; compact client-inspector tabs keep Account, Projects, Orders and Learning readable on desktop and narrow mobile.

## Checks

- SQLite final: 1,068 passed, 25,092 assertions, 140 skipped (1,208 total).
- PostgreSQL: 8 passed, 908 assertions; zero missing foreign-key indexes. Actual synthetic buyer HTTP flow proves before-issue, issued window, administrative hold/release and bounded register query (at most eight queries). Register-only reader denied, other identity not exposed.
- PHPStan zero errors; Pint, TypeScript, SSR/client builds; Vite+ 1,585 formatted/624 linted; 7,464 EN/FR keys, module refs 0, token check clean, 10 Node tests.
- Existing finance-dispute checks still deny actual delivery even though the local grant window is open.

## Screenshots

Actual synthetic PostgreSQL purchase fixture in Chromium English desktop 1440px and French dark phone 390px, issued and not-issued orders, translated states and all four tabs visible. No document overflow or browser errors. Both screenshots reviewed; corrected clipped fourth tab after first inspection.

## Self-review against the guide

Uses the existing immutable order evidence and shared restriction reducer; no buyer impersonation or new access authority. Compact shared inspector, explicit local state and help.

## Data

One additive permission migration; no new financial records in production, live charges, real email or deployment.

## Speed

20 rows per page; batch accepted order projection, grants and bounded restriction events, no per-row payment, provider or file access.

## Questions and gaps

Grant hold/release/revoke controls require separate resource permissions. Historical training purchases and client invitations/account security remain separate follow-ups.

# HubSpot · Workspace connection

## What I did

Added a workspace-scoped HubSpot status, connect and local disconnect flow. The connection asks
only for OAuth access, not CRM access. A server-side token exchange and active-token lookup must
agree on the HubSpot account, configured app and granted scope. The card displays the verified
Hub ID, not the installer's email. HubSpot is not a Workspace sign-in method.

Mount `HubSpotConnection` with `organizationSlug` and `canManage` in the Integrations desk. The
backend independently checks `integrations.manage` on every action. The shared provider index and
catalogs are untouched in this lane. The RouteServiceProvider change adds only the dedicated
module route file; union it with other provider route registrations.

## Checks

- Fake HTTP with `preventStrayRequests`, isolated SQLite: 5 passed, 84 assertions.
- Same fake-only tests on separate PostgreSQL 17: 5 passed, 84 assertions.
- PostgreSQL foreign-key index audit against freshly migrated scratch schema: 0 missing.
- Scoped PHPStan: 0 errors; scoped Pint and component format check pass.
- Whole TypeScript after Wayfinder form generation: process exit 0.

Tests cover authorization, same browser and tenant, replay, pending disconnect, wrong scope,
changing role during provider I/O, mismatched provider account and app, at-rest ciphertext, and
local clearing. No credentials, real contacts, provider accounts or owner databases were used.

## Screenshots

The card has not been mounted in the combined Integrations desk in this isolated checkout. No
browser or live provider success is claimed.

## Self-review against the guide

The card uses the shared Panel, Button, StatusChip, HelpTip and formatting. Callback responses are
private/no-store and no-referrer, without auth middleware that would save OAuth parameters inside a
login-intended redirect. Uses fixed HTTPS endpoints and disables outbound redirects. Never
returns raw provider responses or includes credentials in the browser, flash or audit.
HubSpot's documented confidential app authorization flow uses the app secret and state; this is
not its separate MCP PKCE flow.

## Data

One credential and one pending attempt per workspace. Access and refresh tokens are encrypted;
the short-lived one-use state and browser session IDs are stored only as digests. Local detach
clears the relevant workspace's credentials and invalidates pending/in-flight callbacks, without
uninstalling the app in HubSpot or altering delivery in another workspace. No backfill.

## Speed

Status, connect start, and local disconnect make no provider calls. The callback makes at most
two fixed bounded requests outside database transactions. Rechecks actual actor and connection
generation before saving. The org lookup, pending attempt, and FK predicates are indexed.

## Questions and gaps

Set `WORKSPACE_HUBSPOT_CLIENT_ID`, `WORKSPACE_HUBSPOT_CLIENT_SECRET` and
`WORKSPACE_HUBSPOT_REDIRECT_URI` in deployment secrets. Register the configured trusted HTTPS
origin plus `/integrations/connections/hubspot/callback` on an approved HubSpot app with OAuth-only
scope; configure proxy logging to omit callback query strings. Live consent needs an authorized
HubSpot staging account. This does not yet refresh a token, preview/import a company, sync CRM,
or revoke an account-wide app install. A company preview should be a separate reviewed read path
with minimum company-read scope, refreshed-authority handling, and a clearly named manual action.

Provider source: [HubSpot 2026-09 OAuth guide](https://developers.hubspot.com/docs/api-reference/latest/authentication/manage-oauth-tokens).

### Reviewed integration

Expiry now requires reconnect when the current access token expires. This adapter has no refresh operation; a stored encrypted refresh credential is never treated as a verified live connection. Actual provider fake protocol regression advances two hours and verifies reconnect, no provider calls. SQLite 5/88; actual isolated PostgreSQL combined with Support 7/145. No live credentials or requests. HubSpot will require installation-specific app credentials and approved consent before real use. The app remains installed after local detach; manage provider-side app access in HubSpot separately.

# HubSpot · Preview one company

## What I did

Added an explicit **Allow company previews** action in the existing HubSpot connection card.
Ordinary connection still requests only OAuth. The preview action alone requests the additional
company-read scope, and a preview takes one exact HubSpot company record ID. It shows the name and
domain as plain text. No browsing, import, sync, saving, CRM writes or HubSpot sign-in.

## Checks

See the captured SQLite, PostgreSQL, Pint, PHPStan, npm and build logs next to this report.
Checks cover exact opt-in scopes at exchange and identity, deployment disabled, unauthorized
member, cross-workspace and stale connection, expired/near-expired and revoked credentials,
wrong returned permissions, least projection, and role loss during the provider read. The
PostgreSQL foreign-key index audit found zero. No live provider calls were made.

## Screenshots

Actual Chromium on EN1440 and FR390 (test-only catalog overlay) passed the path from existing
OAuth-only status to explicit simulated consent and then the one-ID preview. It also verified
that the returned private fixture fields do not appear, there was no off-origin traffic, and the
page had no JavaScript errors or horizontal overflow. See `hubspot-needs-consent-en1440.png`,
`hubspot-preview-en1440.png`, `hubspot-preview-fr390.png`, and `chromium.log`.

## Self-review against the guide

Used the existing Panel, Button, HelpTip and Input. Scope is disabled by default on deployment,
and users lacking either integration or Sales permission are not offered the feature. Server
checks both permissions, approved scope and named connection generation independently before
and after outbound I/O. All expired, stale, disabled and provider-rejected reads fail closed.
The rollout needs only a short FR catalog union; no shared catalog is changed in this snapshot.

## Data

An additive boolean records requested consent in the one-time attempt and verified scope on the
connection. Default false preserves existing OAuth-only rows; disconnect clears it. No viewed
company name, identifier, domain, contact detail or provider payload is stored or audited. The
preview response is private/no-store. Returning company ID/name/domain does not link or fetch the
remote domain. Tokens remain in existing encrypted storage.

## Speed

One explicit scoped GET to HubSpot for one record, with fixed name/domain fields, strict timeouts,
no redirects, no retries and no provider I/O on status. Expiry/rejection requires explicit
reconnect; no implicit refresh or alternate broader grant.

## Questions and gaps

Use an approved development app and test Hub with synthetic data. Configure
`crm.objects.companies.read` as a **conditionally required scope** on that app; never make it
mandatory for the ordinary OAuth-only install. Keep `WORKSPACE_HUBSPOT_COMPANY_PREVIEW_ENABLED`
false until the approved staging deployment and actual consent are verified. Existing HTTPS
callback and server-side secret configuration still apply. No real provider account or API was
connected in this lane.

Official documentation: [HubSpot app configuration](https://developers.hubspot.com/docs/apps/developer-platform/build-apps/app-configuration),
[2026-09 OAuth](https://developers.hubspot.com/docs/api-reference/latest/authentication/manage-oauth-tokens),
[2026-09 retrieve a company](https://developers.hubspot.com/docs/api-reference/latest/crm/objects/companies/get-company).

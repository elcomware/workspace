# T11 · Staff Client spaces least privilege

## What I did

Closed the staff management and recipient avatar reads to active organization-wide Portal managers
and the existing Access management override. Authorization runs before loading a management
projection or avatar recipient. Avatar lookup is organization-scoped and successful responses keep
nosniff and private, no-store. Delivery-only staff keep existing inert previews but no management
directory, and their Back link returns to the same Delivery project’s client tab.

## Checks

- Actual baseline production-mode Chromium/PostgreSQL: a synthetic ordinary member returned 200
  for staff Client spaces with canManage false and four grant/contact email projections; the same
  ordinary role failed preview with 403. No production records used.
- Focused SQLite regression: 1 passed, 124 assertions. Whole scoped Portal feature suite against
  disposable PostgreSQL: 6 passed, 531 assertions.
- TypeScript, scoped formatting, Pint and whitespace passed.
- Exact build 81286 passed production-mode Chromium with disposable PostgreSQL. Ordinary
  staff received 403 for management, known and unknown avatars, and direct preview, and saw
  no menu link, preview button or iframe. The same account owned another organization without
  access to the original avatar there. Delivery-only staff retained inert preview, a working Back
  link to the same project’s Client tab, and the authorized Preview as client button without
  the management recipient projection. Portal-only and Access-only staff retained management
  and private, no-store / nosniff avatars. The invited client retained project and published
  download access, and unpublished download returned 404. No browser JavaScript errors.

## Screenshots

Private evidence: `t11-portal-privacy/portal-manager-authorized-en-1440.png` and
`t11-portal-privacy/final-browser.log`. The screenshot uses synthetic names and addresses.

## Self-review against the guide

The UI uses the same explicit/current-or-default organization role context as the backend. The
ordinary staff menu drops Client spaces and the Delivery project no longer offers a forbidden
preview control or loads its iframe from a query alone. Authorized live client routes, approvals,
invites, messages and support authorization are not changed.

## Data

No schema, dependency, fixture defaults, lockfile or workflow changes. Separate synthetic
PostgreSQL/browser data and private ephemeral storage were used. No external contacts or mail.

## Speed

Denied requests exit before recipient projections and avatar lookup. The nav reuses already loaded
permission codes instead of adding a query; authorized avatars are not reused after role changes.

## Questions and gaps

This closes the staff recipient directory and avatar permission gap, not client-specific branding
or a broader Portal capability audit.

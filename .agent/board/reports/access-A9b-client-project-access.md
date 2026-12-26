# Access A9b — client project entitlement detail

## What I did

- Added independent `access.client_projects.view` permission, migrated existing concrete full access administrators, and kept the client identity register permission separate.
- Added the Projects inspector tab, loaded only when selected and authorized. The paginated query is scoped to the selected identity and tenant, uses existing `PortalGrantEligibility` and batched shared-project/contact lookups, and distinguishes available, expired, revoked and unavailable access. Names are withheld if the current project/account context cannot be verified. Approval is shown only when actually available.
- Reused the attached tab, shared register and date formatting. French expiry and approval labels corrected after actual browser inspection. No mutation, private project links or sensitive details in this slice.

## Checks

- SQLite full exact code suite: 1,064 passed, 24,914 assertions, 140 skipped (1,204 total). Initial scratch run lacked the PHP bcmath extension; restored the extension, not a code workaround, and reran.
- PostgreSQL focused client accounts and staff portal privacy: 2 passed, 218 assertions; missing foreign-key indexes: 0.
- PHPStan zero errors; Pint passed; TypeScript and client/SSR build passed; Vite+ 1,577 formatted/622 linted; 7,423 EN/FR translation keys consistent; module boundary and token checks, nine staff navigation tests passed.

## Screenshots

Actual synthetic Chromium desktop (1440px) verified available/revoked, expiry and approval; French dark phone (390px) verified actual records and translated labels with no overflow or browser errors. Separate French register-only reader sees no Projects tab and server returns 403. Screenshots inspected locally. No real data.

## Self-review against the guide

Shared TabList, Panel, Button, PersonAvatar, locale date formatter, chiseled register styles reused. Project access count remains historical on the Account tab; actual status must be read on the independently authorized Projects tab.

## Data

One additive permission migration. Synthetic SQLite and PostgreSQL scratch only; no owner database changes or deployment.

## Speed

20 records per page; batched project/contact eligibility and one tenant-scoped record query, no per-row remote fetch. No queue or cache changes.

## Questions and gaps

Separate client project revocation/invitation controls, purchase and learning entitlement detail/actions, account security and remaining route families continue in subsequent PRs.

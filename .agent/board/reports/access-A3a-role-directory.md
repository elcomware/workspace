# A3a — Role directory and accurate permission review

## What changed

A dedicated Access > Roles & permissions route provides a tenant-scoped paginated role register, searchable canonical operation matrix and contextual permission/member inspector. Only registered operations have selectable states. Direct, inherited, absent and unavailable are distinct; legacy exact grants are separate and collapsed by default. Member counts and assignments require independent global assignment-read permission. The phone role list becomes a searchable selector. Uses the existing chiseled design system, attached tabs and bilingual catalogue.

The old Settings permission navigation is replaced by Access. Legacy manager actions remain available via the authorised Manage roles link. Generic settings no longer project role definitions, assignments or member contacts to users without the applicable legacy authority. Existing individually authorized approval requests are preserved. The new register is read-only; canonical role creation, mutation/delegation, team and client lifecycle work are later slices.

## Verification

Restored from GitHub after the computer filesystem rolled back. Red test on exact main returned 404 before route creation. Role and approval targeted PostgreSQL: 2 tests, 190 assertions. Foreign-key index audit: 0 missing. Whole SQLite: 1044 passed, 24,201 assertions, 140 skipped. PHPStan 0, Pint passes, TypeScript and SSR build pass, full VP 1554 formatted and 616 linted files, module isolation 0 references, token check TOTAL {}. Earlier actual Chromium synthetic verification covered English light and French dark desktop and English dark and French light phone, independently authorised member inspector and read-only user; no overflow or page errors. Final mobile selector visual verification and exact hosted CI required before merge.

## Data and scope

No migration, production database, seed or deployment changes. Synthetic database only. No new write capability, invented permission, member email or hidden assignment data in the role directory. No new dependency or lockfile changes.

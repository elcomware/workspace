# A4a · Document Studio resource reads

## What I did

Registered independent document read abilities: own correspondence, organisation-wide correspondence, brand profiles and templates. The Studio index, both staff menus, dashboard and reporting handoff use explicit document read authority. Visible revision totals use the same ownership boundary as visible records. Merge source groups only load when the user has relevant domain read authority; other domains' broader authorities are replaced as those domains migrate.

The read-only Studio opens the library rather than showing a nonfunctional editor. It exposes only authorized tabs, real saved versions and a read-only paper preview with a return action. Draft creation, duplication, archive and CSV controls are not shown to a viewer. Existing authorised editor workflows are unchanged.

## Checks

- Before the final UI refinements: full suite 1,078 passed, 25,616 assertions, 140 skipped.
- Final targeted SQLite Documents suite: 10 passed, 400 assertions; current-template lookup one query, five hydrated models.
- PostgreSQL Documents suite before final display-only flags: 10 passed, 388 assertions; zero missing foreign-key indexes.
- TypeScript, Vite and SSR build, VP check, PHPStan (before display-only flags), navigation 12 tests and module boundaries passed; 7,599 consistent translation keys.
- Initial new negative test reproduced unauthorized document index HTTP 200; final denied HTTP 403. Tests also verify independent brand/template access and scoped revision totals.
- Final real Chromium browser: executive English desktop 200; French dark phone reader 200 with one own record, no editor or save buttons, actual paper preview and back; unrelated sales-order reader 403 and document navigation eligibility false.

## Self-review

No cross-tenant document data or unrelated merge groups are returned. No new editing authority and no broad runtime fallback for reads. The document-wide write permission remains pending its own operation-level migration. No claim of completing the overall permissions work.

## Data

Migration 000067 registers read abilities and maps established staff roles, leaving volunteers without automatic access. Existing synthetic SQLite upgrade checked. No owner data or real customer records touched.

## Speed

Version totals are scoped in SQL; shared brands/templates and merge source groups are not queried when unpermitted. Migration reads predecessor role grants in batches. Existing document history eager-loading budget remains unchanged.

## Questions and gaps

Convert document creation, updating, review, archive, letterhead and template mutations, export controls and cross-module draft links to exact permission operations. Remove the superseded module-wide write permission only after its consumers have been converted.

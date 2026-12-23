# M3 · Styled canonical homepage draft preview

## What I did

Use the actual public homepage renderer only for the configured public tenant's first site and exact home route. The unsaved layout is passed through the existing same-origin, exact frame source and ephemeral token handshake. The public endpoint still reads published data only. Preserve the existing protected fallback for noncanonical and other-tenant pages. Fix the token query separator and the narrow phone preview toolbar.

## Checks

- Red: missing canonical-home marker failed; green: 6 tests, 209 assertions, including a second real site, guest redirect, ordinary member denial, foreign organization's page denial, published-only EN/FR preview and noindex. Scoped PHPStan/Pint, VP lint/format, TypeScript and SSR build pass.
- Actual EN1440 light, FR390 dark and FR320 dark in disposable PostgreSQL, authenticated editor and independent guest. Synthetic unsaved text visible inside the correct public renderer only; absent raw HTTP and guest response even with the same query value. Four stylesheet links loaded; no page errors or save/publish requests.
- Mobile red: prior toolbar clipped Close and device hit areas were 40px. The first narrow CSS draft still yielded 40px due to the specific shared rule; actual computed styles identified the tie. Narrowed the preview tabs selector, reran and verified all device buttons and Close at least 44px inside 390/320 viewport, keyboard device selection, identical iframe source, Escape and explicit Close. Desktop remains one row.
- Exact source `6e29ffa4ca5adcdb4d389dca1a3e3636f42b439b`: [hosted CI 51322484417](https://github.com/elcomware/workspace/actions/runs/51322484417), all steps successful.

## Screenshots

Actual settled homepage renderer, EN desktop and FR phone. Inspected corrected FR390/320 device controls and the full styled public header/hero. The generic preview was previously a list of flattened menu links and repeated headings; the configured homepage now uses its real presentation.

## Self-review against the guide

No tenant data made public, no draft encoded in URL, no publication, no external integration. Preserve public renderer and existing authentication/authorization. No global specificity escalation or other-dialog size change.

## Data

Disposable synthetic fixtures. No schema changes or live data operations.

## Speed

Route-owned stylesheet remains scoped; no measured change to shared-route budget claimed. Full integrated retest remains required.

## Questions and gaps

Other noncanonical and private templates still use the authenticated generic saved-draft renderer; tenant-aware visual parity and all template flows remain separate work. Builder chrome translation is handled separately. No production claim.

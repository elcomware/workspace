## What I did

Prevented a one-language publication from replacing the other language's existing authored home or service copy with blank values. Added the six authored homepage sections to the first review import, guarded repeat imports against altered layouts, and retained the in-memory draft preview even when no record is published in that language. Updated the owner review instructions to identify the populated staging snapshot, not just fallback pages.

## Checks

| Check                              | Command                                         | Real observed result                                                                                                                         |
| ---------------------------------- | ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------- |
| Focused publishing and offer alias | Pest, isolated SQLite                           | 21 passed; 685 assertions                                                                                                                    |
| Static analysis                    | PHPStan on two changed PHP classes              | 0 errors                                                                                                                                     |
| Formatting                         | Pint changed PHP                                | passed                                                                                                                                       |
| Module cross-references            | php scripts/agent/xmod.php                      | 0 refs                                                                                                                                       |
| TypeScript                         | npx tsc --noEmit                                | exit 0                                                                                                                                       |
| Frontend                           | npm run check                                   | All 1050 files formatted; no warnings or lint errors in 477 files                                                                            |
| Release frontend                   | npm run build:ssr                               | exit 0                                                                                                                                       |
| Actual server rendering            | Two isolated SQLite fixtures and local Node SSR | 8 initial HTML responses: correct EN/FR hero and three service links for published locale; authored fallback for the unpublished counterpart |
| Hosted exact source CI             | GitHub Actions 51414343428                      | success                                                                                                                                      |

## Screenshots

No new layout design. Actual SSR HTML was examined for both publication orders. Chromium launch failed with a local socket permission error even on the approved retry; a hydrated browser screenshot is not claimed.

## Self-review against the guide

No new strings, controls or tokens. Default first-publication layout explicitly uses six existing front-page sections. Review must include actual populated media and offer links.

## Data

Two independent local synthetic SQLite fixtures, plus focused tests. No demo seeders, real owner data, published content on the live domain, new migrations or external deliveries.

## Speed

Filter operates on the already hydrated feed; no new queries or cache. No measured performance improvement claimed.

## Questions and gaps

A populated ARM/PG18 staging candidate must undergo both SSR and hydrated review, exact revision/asset/offer approval, and real hosting checks. The local data fixtures deliberately contained no actual approved media or offers.

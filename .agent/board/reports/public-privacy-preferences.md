# Public privacy preferences

## What I did

- Added a discreet bottom-left privacy shield, hover/focus hint and keyboard-accessible preferences dialog for public pages.
- Required-only is the default; theme persistence is optional, and withdrawal removes the saved theme.
- Connected the summary to published localized CMS privacy content on demand; unpublished content stays private. Added a Privacy policy page starter and canonical policy route.
- Added browser preference tests and backend publication/isolation coverage.

## Checks

| Check                    | Command                                                                                    | Real final output line                                                      |
| ------------------------ | ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------- |
| Pest                     | `vendor/bin/pest --parallel`                                                               | 849 tests; 825 passed, 24 skipped, 19151 assertions; result passed          |
| Types                    | `npm run types:check`                                                                      | Exit 0, no diagnostics                                                      |
| PHPStan                  | `vendor/bin/phpstan analyse --memory-limit=2G`                                             | result passed, errors 0                                                     |
| Pint                     | `vendor/bin/pint --test`                                                                   | result passed                                                               |
| Format and lint          | `npm run check`                                                                            | All 1189 files correctly formatted; no warnings or lint errors in 495 files |
| Module boundary          | `php scripts/agent/xmod.php`                                                               | 0 refs                                                                      |
| CSS tokens               | `python3 scripts/agent/tokenize.py resources/js/pages/site/components/privacy-control.css` | TOTAL {}                                                                    |
| Media                    | `php artisan media:doctor`                                                                 | Media storage is healthy.                                                   |
| Fresh install            | scratch SQLite `php artisan migrate --seed`                                                | Completed; seeded application opened in browser                             |
| Owner database migration | Not run                                                                                    | No migrations added; owner database untouched                               |
| PostgreSQL index audit   | Not run locally                                                                            | Scratch SQLite is not a PostgreSQL audit; hosted checks pending             |

## Screenshots

Actual English desktop hover and dialog, French mobile dialog; screenshots captured on synthetic local app, provided separately. Browser verified focus restoration, consent persistence, withdrawal, canonical policy, mobile scrolling and no overflow or page errors. Dark and remaining width matrix not yet reviewed.

## Self-review against the guide

The floating shield and modal use public theme tokens; local UI uses existing translations and no optional tracking provider is claimed. Legal text still requires owner review.

## Data

No migrations or seeders changed. Scratch app data only; no owner or production database modified.

## Speed

No background jobs or indexes. CMS summary is requested only on explicit dialog opening, returns two published fields, and is not cached. Browser preferences remain local.

## Questions and gaps

Publish reviewed policies before launch. This is not legal compliance certification. No deployment was performed.

## Owner visual review follow-up

Revised shield to obsidian and gold, compacted the modal into separated rows with a high-contrast brand header, shortened EN/FR disclosures, and capped the mobile modal at 76dvh. Actual 390×844 French browser check: dialog height below 80% of the viewport; primary action at most 48 px; consent saving, withdrawal and keyboard interaction passed without page errors or horizontal overflow. Desktop EN and mobile FR screenshots recaptured. Focused PHP tests 19 passed, 419 assertions; preference helper checks 3 passed; full frontend format, lint and types passed; SSR/client builds and CSS token audit passed. No new deployment or provider tracking.

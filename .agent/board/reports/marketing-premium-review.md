## What I did

Rebuilt the existing Marketing campaign-planning view against the approved editorial command-centre reference. It is the same workspace, routes, permission model and campaign states: the layout now puts a compact metric and overdue-action row above a real dated planner and the journal, with the campaign register and website enquiries below.

- `Modules/Marketing/resources/js/Pages/marketing/index.tsx` and `marketing.css`: compact first row, proportional two-column workbench, responsive journal image rows, source counts and bars, compact schedule. Shared Button, Panel, DataTable and formatter stay in use. Proposal, signed and article columns remain selectable from Columns; phone retains its signed-result details.
- `CampaignPlanner.tsx`, `calendar-window.ts`: two-week date window with previous/next/today, grouped month/day headers, inclusive stored date spans, single-date points with adjacent labels, readable phone list and the existing campaign edit dialog. Missing end dates remain single target dates, not invented durations. Owner follow-up: independent content-height columns place Campaign schedule immediately under Calendar and Website enquiries under Journal, maintaining a measured 10px gap in all five browser views without filler or CSS visual reorder; the mobile DOM follows Calendar, Schedule, Journal and Website enquiries. The narrow desktop identity rail shows only the complete campaign name and edit action; redundant thumbnails, date, channel and status remain visible in the phone list, not beside desktop timeline cards.
- `ContentItem.php`, `PublishingSiteContent.php`, `MarketingDashboardData.php`: optional published image-slot keys only; actual tenant's public media slots are resolved once in a batch, smallest available public rendition used. Draft image keys and raw URLs are not projected. The existing locale-aware article titles/summaries are used; safe glyph fallback when no image is available. No new permission or data write path.
- `marketing-planner.test.mjs` and `PublishingSiteContentGroupingTest.php`: date boundaries, exact target points, monthly headers, source count geometry, live localized cover provenance and one batched slot lookup. Added paired EN/FR marketing catalogue keys and regenerated merged catalogues.

## Checks

| Check                              | Command / evidence                                                                                   | Real result                                                                                                                                                             |
| ---------------------------------- | ---------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Calendar/source geometry           | `node --experimental-strip-types --test scripts/agent/marketing-planner.test.mjs`                    | 5 pass, 0 fail                                                                                                                                                          |
| Frontend format and lint           | `npm run check`                                                                                      | All 1200 files correctly formatted; no warnings or lint errors in 499 files                                                                                             |
| TypeScript                         | `npm run types:check`                                                                                | Exit 0, no compiler diagnostics                                                                                                                                         |
| Client and SSR                     | `npm run build:ssr`                                                                                  | Exit 0; SSR built in 2.91s                                                                                                                                              |
| Module isolation                   | `php scripts/agent/xmod.php`                                                                         | 0 refs                                                                                                                                                                  |
| Token audit                        | `python3 scripts/agent/tokenize.py`                                                                  | TOTAL {} dry run                                                                                                                                                        |
| Translation catalogues             | `php scripts/agent/build-translation-catalogues.php --check`                                         | en/fr 5541 keys; consistent                                                                                                                                             |
| PHP syntax                         | `php -l` on three changed PHP files and grouping test                                                | No syntax errors                                                                                                                                                        |
| Public slot proof                  | Scratch app CLI, exact SQLite-only path, rolled-back draft update                                    | ContentItem 2 queries for 12 pages; published image unchanged; 13 Marketing read queries for 3 articles / 4 campaigns, 3 public thumbnails, actual French article title |
| Media storage / fresh install      | Fresh isolated SQLite DB + storage, `php artisan migrate --seed --force`, `php artisan media:doctor` | Media storage is healthy; 0 public leaks, 0 orphan files                                                                                                                |
| Pinned Pint                        | Pint 1.33.0, exact locked revision, whole-tree test-only mode                                        | {"tool":"pint","result":"passed"}                                                                                                                                       |
| Pest / PHPStan                     | Composer locked dev install dry-run                                                                  | Not run locally: PHP 8.6.1 is outside locked brianium/paratest 7.20.0's ~8.3 / ~8.4 / ~8.5 range. No dependency changes or workaround. Hosted CI required.              |
| PostgreSQL fresh/index audit       | Not run                                                                                              | No PostgreSQL server in this scratch runtime; hosted CI required.                                                                                                       |
| Owner development database migrate | Not run                                                                                              | No new migrations; owner data not accessed.                                                                                                                             |

The first scratch media doctor run found 653 orphans created by two independent synthetic seeds sharing a storage directory. Recreated a separate fresh DB and empty storage root, then verified zero issues rather than deleting files. Final browser captures used another fresh, separate synthetic database and storage pair.

## Screenshots

Actual before/after browser evidence was captured with synthetic fixtures, inspected at 1586 x 1008 and 1440 x 900 English light, 390 x 844 English light, 1586 x 1008 French dark, and 390 x 844 French dark. Five final views had no viewport overflow or page errors; the desktop rail contains only complete campaign names, with no visible duplicated thumbnails, channel icons or date/status text. The phone list retains all these details. Every visible public-media image request loaded successfully. Previous/next date period and Today worked; a campaign planner row opened the existing edit dialog. An actual Journal Plan campaign workflow saved a synthetic QA campaign in the scratch database after the screenshots. No external publishing occurred. Evidence ZIP and desktop PNG supplied separately, not committed.

## Self-review against the guide

Shared staff shell and design tokens unchanged, no duplicate navigation, true calendar date ranges, real article and result records, compact shared table and no artificial data. Phone stacks content and preserves permission-controlled result details. The Journal's compact list may scroll when it is longer than the reserved region. An empty website enquiries state truthfully shows zero recorded submissions in this seed; no campaign reach or provider integration claims were introduced. Provider names use distinct functional glyphs and the real channel label rather than an invented third-party logo.

## Data

No migration, seeder, production database, secret, lockfile or workflow changes. Fresh SQLite synthetic databases only; a single draft privacy probe was rolled back, and a QA campaign was saved only to synthetic data after screenshots.

## Speed

No per-article query: the existing Publishing grouping read remained 2 queries for 12 pages. The Marketing read used 13 queries for 3 articles / 4 campaigns, with one bounded batch of public slots, existing cache and lazy smallest available renditions. No new queue, index or cache invalidation policy.

## Questions and gaps

Hosted CI must run the locked PHP suite and PostgreSQL build. The first hosted run identified a single docblock spacing issue; the exact pinned Pint version repaired that line and passed in whole-tree test mode locally. Actual provider-specific logo assets were unavailable for these channels, so accessible functional channel glyphs are used. Nonzero source-bar geometry was unit-tested; the actual seed has zero website form submissions, so evidence uses the true empty state. No live provider or production deployment was exercised.

## Integration

Merged main `a4d723592007c4503c4ccef482a818f04d47baed` into the reviewed Marketing head. Canonical domain catalogues combined without conflict; regenerated both dictionaries. The pre-integration hosted suite (run 51695792161) passed.

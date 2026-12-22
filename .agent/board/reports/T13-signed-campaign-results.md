## What I did

Campaign outcomes now distinguish actual signed contracts from enquiries and opportunities, with exact signed proposal values grouped by ISO currency and only for existing Finance/Sales/Access roles. The relation is contract → proposal → opportunity → enquiry → explicit campaign; no visit, account, or contact inference. Signed values exclude tax and do not represent payments or recognised revenue. Missing proposal lines have unavailable amounts instead of zero.

- Typed Sales attribution contract and scoped implementation, Marketing dashboard DTO and responsive table/card.
- French concise labels and restricted-role regression, synthetic PostgreSQL decimal verification.

## Checks

| Check            | Command                                                | Real final output line                                                                         |
| ---------------- | ------------------------------------------------------ | ---------------------------------------------------------------------------------------------- |
| SQLite           | pest CampaignSignedResultsTest and CampaignResultsTest | 2 passed, 83 assertions                                                                        |
| PostgreSQL       | same suite in fresh scratch database                   | 2 passed, 84 assertions                                                                        |
| Scoped PHPStan   | changed PHP source                                     | errors: 0                                                                                      |
| TypeScript/build | npm run types:check && npm run build:ssr               | exit 0, build 17502                                                                            |
| Chromium         | real synthetic campaign dashboard                      | PASS actual campaign-attributed signed counts and separate exact ISO desktop and French mobile |

Repository-wide Actions gate pending at time of report.

## Screenshots

Private test evidence: t13-signed-campaign-browser/signed-campaign-en-1440.png and signed-campaign-fr-390.png. Exact per-currency figures are visible, no overflow or JS errors.

## Self-review against the guide

Compact phone signed summary keeps existing metadata; no fake analytics, no repeated navigation. Existing campaign page unchanged outside signed results. Full additional viewport/dark matrix still belongs to final integrated walkthrough.

## Data

No migration or seed changes. Only disposable fresh synthetic test database. No owner data, no production rates.

## Speed

One grouped query for eligible roles only, no per-campaign fetch. No new indexes, queues or caches.

## Questions and gaps

Page capture indicators and consent-aware visitor analytics are separate tasks. SQLite cannot guarantee exact NUMERIC aggregation, so signed currency amounts are explicitly unavailable there.

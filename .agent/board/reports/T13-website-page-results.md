## What I did

Report actual submitted Contact enquiries, with the recorded previous page only when it matches the bounded published route catalog. Count distinct linked opportunities through explicit enquiry identity within the same organization. No guessed visits, unique people, first-touch attribution, conversion rate or revenue. Unrecorded/referrer-blocked/invalid sources stay in an explicit unknown bucket, and no raw referrer, UTM, email or private metadata is projected. New panel data is provided only to existing Marketing/Access managers.

- Central canonical page-route catalog reused by the public Contact intake and Sales grouped reporting.
- Exact scoped Sales contract with an unavailable fallback; compact responsive Marketing totals and breakdown.

## Checks

| Check            | Command                                                                                              | Real final output line                                                                                               |
| ---------------- | ---------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| SQLite           | WebsitePageResultsTest and MarketingLocaleTest                                                       | 2 passed, 38 assertions                                                                                              |
| PostgreSQL       | page results, MarketingLocaleTest, campaign results, signed results and PublicEnquiryAttributionTest | 6 passed, 185 assertions                                                                                             |
| PHPStan          | scoped support, controller, Sales query and Marketing DTO                                            | errors: 0                                                                                                            |
| TypeScript/build | npm run types:check && npm run build:ssr                                                             | exit 0, build 66342                                                                                                  |
| Chromium         | actual two anonymous synthetic Contact submissions then staff view                                   | PASS two genuine synthetic Contact submissions, recorded known and direct unknown, scoped staff EN/FR no JS/overflow |

Repository-wide Actions pending.

## Screenshots

Private browser evidence: t13-page-results-browser/page-results-en-1440.png and page-results-fr-390.png. Final narrow table has separate aligned count columns and readable source labels.

## Self-review against the guide

Existing panel and HelpTip, concise English/French copy, no duplicated navigation. Recorded source is a supplied bounded hint, not an independently verified visitor path. The report does not imply consent-aware visit tracking.

## Data

No migration, seed changes or new tracking. The only submissions were isolated synthetic local test data, with no external mail or customer data.

## Speed

One grouped query with scoped distinct counts and no per-row queries, available only for eligible managers. No new cache or queue.

## Questions and gaps

Actual visit analytics and visit denominators are separate; conversion/attribution and consent policy must be defined and verified before those figures are surfaced. Current known sources intentionally match the existing bounded intake routes only.

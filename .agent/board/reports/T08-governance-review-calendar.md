## What I did

Added a manually configured per-legal-entity governance review calendar. Review dates use immutable revisions, with explicit effective dates, source reference and a recorded completion. Scheduled dates cannot silently supersede a completed review. Only existing organization-wide Access managers can read or act, and cross-entity requests are refused. Governance in the main sidebar contains Controls & evidence once and the new review calendar.

- Scoped migration, action, query and routes; exact civil dates and preserved history.
- Real create, reschedule and completion forms, title search, pagination, date field, legal entity picker and concise help.

## Checks

| Check                | Command                                  | Real final output line                                          |
| -------------------- | ---------------------------------------- | --------------------------------------------------------------- |
| SQLite               | GovernanceReviewCalendarTest             | 1 passed, 70 assertions                                         |
| PostgreSQL           | same feature test                        | 1 passed, 70 assertions                                         |
| PHPStan              | scoped action, query and controller      | errors: 0                                                       |
| PostgreSQL race      | two concurrent completion workers        | completed; rejected; completions: 1; events: 1                  |
| FK index audit       | php artisan db:index-audit               | Missing foreign-key indexes: 0                                  |
| TypeScript and build | npm run types:check && npm run build:ssr | exit 0                                                          |
| Chromium             | actual test create/history/FR completion | PASS create → actual history → FR completion, no JS or overflow |

Repository-wide GitHub gate pending.

## Screenshots

Private synthetic browser proof: t08-governance-browser/review-calendar-en-1440.png, review-history-en-1440.png, review-history-fr-390.png, review-completed-fr-390.png. Search is scoped, history has a separate panel, the narrow page scrolls naturally.

## Self-review against the guide

Compact title, responsive rows and help instead of long explanatory copy. The shared editor centering change is tracked separately. The full integrated dark/viewport matrix remains pending.

## Data

One additive migration, no seeder or business rates changed. Only isolated scratch PostgreSQL tested. The original date and source remain in history.

## Speed

Indexed composite organization/entity/item constraints, page-scoped grouped revision queries, paginated history and search. No new queue or caching.

## Questions and gaps

This records verified dates supplied by the organization. It does not automatically derive statutory deadlines, submit declarations, or schedule external communications. Regulatory policies and legal values remain configurable by the owner.

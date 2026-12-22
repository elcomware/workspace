# M4 · Reuse the dashboard's request-local display summary

## Scope

Real cold Dashboard query trace showed role title, inbox active-member lookup and unread aggregate performed twice: once by shared navigation middleware and again by the Dashboard controller. Reuse the already calculated **presentation-only** role and badge values for the same user and selected organisation within the exact HTTP request. No cross-request cache, permission reuse or change to independent membership/permission checks.

## Verification

- Red regression: the unread aggregate ran twice instead of once. Green verifies one inbox aggregate and one primary role title query, the same display value in both shared and dashboard props, distinct organisation data, and fresh unread count after the next request. An authenticated synthetic test route deliberately supplies a mismatched organisation display snapshot; the controller falls back to its own correct reads.
- SQLite and separate PostgreSQL: 11 tests / 168 assertions with Dashboard and shared inbox suites. Pint/PHPStan passed. Exact candidate CI and independent review required.
- Actual same seeded PostgreSQL read-only kernel GET: Dashboard 53 → 50 SQL queries, both HTTP 200, exactly 218,051 response bytes each. The change removes the three measured duplicate reads; not a comprehensive query or latency target pass.

## Remaining

Dashboard is still above the 30-query ordinary-list target. Other repeated access queries were identified but deliberately not cached for authorization; profile additional module read models and measure representative larger workloads. This slice does not certify real staging HTTP latency, Redis isolation or all M4 acceptance criteria.

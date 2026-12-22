# T14 · Read only what Reporting shows

## What I did

The visible Reporting screen does not use saved report names, recent runs, source catalogues or preview aggregates. Stop constructing and sending these unused props, including private report metadata. Keep the exact visible portfolio data, links, date, chart, export and print. Resolve the current membership and its effective permissions once for the visible read.

The existing report execution route now checks a positive numeric ID, tenant and scope before aggregation. An organization report remains executable by authorized roles; a private report is executable only by its owner. Existing unit-scoped records have no verified unit binding, so requests fail closed and new unsupported unit reports are rejected without changing or deleting stored reports.

## Checks

RED reproduced unwanted reports data in the response. SQLite and PostgreSQL each 5 tests / 219 assertions green, including unchanged finance permission tests, run counts, allowed/denied routes, malformed ID and private ownership. Focused PHPStan and Pint clean; frontend check, types and production client/SSR builds passed. Independent review checked the existing Finance privacy regression and preserved all substantive assertions.

## Screenshots

Actual synthetic PostgreSQL Chromium EN1440 rendered working Reporting chart and metrics, and the dedicated project-results.csv download still succeeded. No JavaScript errors or off-origin traffic.

## Self-review against the guide

No visual workflow or finance calculations changed. Removing unused props does not remove visible controls. The existing role gate and finance source guard remain unchanged, with the scope restriction added before any aggregation.

## Data

No schema or record deletion, no changes to financial posting, values or source data. Existing report runs and saved records retained. Unit execution awaits a verified unit binding; do not extrapolate organization data into a unit report.

## Speed

For 5 versus 500 synthetic saved runs, the new full response stays at 28/28 queries and identical 137319/137319 bytes in PostgreSQL. No registry preview aggregation or saved report query is needed by the current dashboard. No background worker or live provider invoked.

## Questions and gaps

A future saved-report UI should explicitly implement the unit target and result-file access, including role and tenant checks, before offering those workflows. This slice does not claim completed result-file export or all Reporting functionality. Hosted checks required.

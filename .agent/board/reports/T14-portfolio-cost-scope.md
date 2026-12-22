# T14 · Delivery portfolio cost query scope

## What I did

Limit time-entry and delivery-log cost queries to the displayed project IDs, without changing global record discovery, the Finance expenses contract, or selected project calculations.

## Checks

- Regression failed before the change because the time query had no project restriction.
- PostgreSQL and SQLite each passed 2 tests / 85 assertions, including the project setup workflow. Scoped PHPStan and Pint passed.
- The regression verifies both SQL restrictions, the same visible payload after excluded costs are added, unchanged finder scope, and access to the excluded project's own costs when selected.
- Actual Chromium on a disposable PostgreSQL database opened the project detail and filtered portfolio; the global finder retained outside-page records and no JS errors were emitted.

## Speed

Seven warm calls per variant on PostgreSQL, same fixture and 18 queries per call. Payload length 2,912 bytes and SHA-256 7d7f4db00f5de6c59c192759753725ec2a8739b21222a7012297cef1ef0a1542 identical at each scale.

| Off-page logs | Before median | After median |
| ------------- | ------------: | -----------: |
| 0             |       7.36 ms |      8.23 ms |
| 2,000         |      12.25 ms |      7.87 ms |
| 10,000        |      29.38 ms |      7.53 ms |

No latency SLA claimed; the regression enforces scope and output, not timing.

## Data and self-review

No migration, dependency, cache, permission, financial calculation or user data change. Synthetic records only. This slice does not cover other organization-wide query paths.

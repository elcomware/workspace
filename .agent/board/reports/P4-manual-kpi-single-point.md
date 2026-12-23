# P4 · Manual reading eligibility and single observations

## What I did

Clear entered reading and note whenever date changes. Do not submit manual values for an automated source window or future date, and give a short reason. For a single measured period, render individual actual/target points rather than an invented area/trend; include zero for signed values, offset equal points horizontally.

## Checks

- Exact hosted PR #263 source 735741d77dfc11dc96490b375d3d6da772324108, [run 51305023530](https://github.com/elcomware/workspace/actions/runs/51305023530): success. Pest 24 skipped, 743 passed (16720 assertions); PHPStan [OK] No errors; Pint PASS 1709 files; VP 927 formatted, 453 lint clean; 0 refs; TOTAL {} dry run; Media storage is healthy; SSR, TypeScript and fresh PG passed.
- Actual isolated PostgreSQL browser EN 1440 and FR 390 dark, seeded single positive measurement: two points, future date hides submission, changing back clears value and note; no overflow or writes.
- Separate strictly disposable signed synthetic fixture, actual = target = -4: two points at same y and distinct x in both profiles; zero reference visible, no false trend. Future and stale guards repeat. All four actual screenshots visually inspected. No manual submit. Existing P4 backend tests cover configured source authorization; automated source UI window was not independently exercised in these two current fixtures.

## Screenshots

EN desktop and FR phone signed and positive cases. Full app state matrix remains for integration.

## Self-review against the guide

No interpolation or causation from one observation. Accessible labels and short guidance retained. Do not hide known zero or fabricate a missing value. No change to server validation or scoring.

## Data

No migrations or real reads/writes. Disposable fixture only, synthetic login/preferences and synthetic seed values.

## Speed

No new query or network request from the chart; ordinary multi-point rendering unchanged. Date change clears local state.

## Questions and gaps

Exact report CI and integrated role/state verification; real staging host remains open.

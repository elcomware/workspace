# M2 — Current contact-account eligibility for portal grants

## Change

An active, unexpired portal grant is insufficient if its contact now belongs to a different client account than the current project. The common eligibility check is applied to external access, landing and project switching, staff preview/branding and the locked client decision. Grouped contact lookups are constrained to the selected tenant and grant contact IDs. Preserve historical grant rows and other still-valid projects; no wider access or actual customer data modifications.

## Verification

- Actual synthetic regression before: old user had a legitimate grant, project reassigned with access disabled and then reenabled, direct route returned 200 and disclosed the new account project. After, old direct route and actions return 403; old landing excludes the project, unrelated valid grant remains, correct new client can see its invoice, explicit stale staff preview gives no-preview and branding returns 404. Independent scoped SQLite and PG17 both 8 tests / 742 assertions. Scoped PHPStan and Pint passed.
- Combined application browser before: stale moved grant returned 200 and appeared on landing. After: 113 actual bounded assertions in isolated PostgreSQL and real SSR/Chromium, current stale grant returns 403 and is absent on landing; valid authorized invoice remains visible and sibling/wrong access denied. Other real billing preview checks belong to the independent invoice correction.
- Root combined focused SQLite 11 passed/299 assertions with two expected PG-only skips; PostgreSQL 14/708, full PHPStan zero, module boundary audit zero and full scoped frontend check passed.
- Exact source `6f7269648dbf15713bb4993228600b2c1cee4322`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51339291844) completed successfully.

## Remaining

This closes the stale-grant sequential access path only. Transferring an established project with old client history, pre-existing mixed-account imported history and independently initiated in-flight writes require separate prevention, quarantine and concurrency gates. No assertion that this change makes every historical transfer safe. No real client accounts or external providers were used.

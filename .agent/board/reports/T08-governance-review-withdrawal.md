## What I did

Added an explicit way to withdraw the exact pending governance review revision, including a future-only initial review. Withdrawing does not delete or edit the original dates or reference. The history identifies the withdrawn revision, and a replacement can use the same effective date with a new version. If there is an existing effective review, withdrawing its future revision leaves the effective review intact.

## Checks

- Test-first failure: the requested withdrawal did not exist (405). PostgreSQL and SQLite now both pass the original, withdrawal and post-lock authority flows (3 tests, 127 assertions).
- An actual two-worker PostgreSQL retry returned one withdrawal and one rejection: one original revision, one withdrawal and one audit event.
- Four actual PostgreSQL lock-wait races first committed incorrectly, then each returned 403 after the fix. Creation waited on the entity lock; reschedule, withdraw and complete waited on the item lock. The other connection suspended membership, removed the organization-wide role or unverified the user before releasing the lock. Each corrected transaction left item, revision, withdrawal, completion and audit counts unchanged.
- Scoped PHPStan (zero errors), Pint, configured frontend formatting and diff check passed.

## Screenshots

- scheduled-review-en-1440.png: a future review has an explicit withdrawal action.
- withdraw-confirm-fr-390.png: the shared confirmation explains why the dates remain in history.
- withdrawn-history-fr-390.png: revision 2 uses the same 24 December effective date and a corrected 3 January due date; revision 1 still shows its 29 December due date, original source and withdrawal time.

Exact Chromium build review-calendar-DZgudB3r.js passed on isolated PostgreSQL in English desktop and French at 390px with no browser errors or horizontal overflow. Database verification confirms two revisions (only the original withdrawn), zero completion rows and zero missing foreign-key indexes.

## Self-review against the guide

The existing access.manage route gate and the tenant/entity/item scope are retained. Each write rereads the exact active membership, verified user and organization-wide permission after acquiring its locks. The action rechecks the exact still-pending revision under the entity and item locks; already-effective, completed, stale, unowned and repeated requests fail. An editor opened before withdrawal cannot reschedule as if it had seen the withdrawal. Completion ignores withdrawn revisions.

## Data

A separate additive table records the actor and withdrawal time with composite scoped foreign keys. The original revision and dates are immutable. The legacy effective-date uniqueness rule becomes a scoped index because withdrawn and replacement revisions may share a date. The action prevents two live versions from using that date. Rollback refuses once withdrawal history exists, rather than erasing evidence or reactivating a withdrawn schedule.

## Speed

Withdrawal uses existing entity and item locks. List and history use page-scoped reads and indexed revision filters. No extra queues, external calls or notifications.

## Questions and gaps

No legal date is calculated. Creation idempotency is independent; there is no new creation identifier in this correction.

# P8a — Private personal work foundation

## Delivered

Owner-scoped personal task series and occurrences with optional authorized project or goal contribution links. Recurrence uses pinned timezone, strict civil dates and bounded creation/reschedule windows; generation is idempotent under the series lock and unique local occurrence key. Single occurrence/future edit preserves completed/skipped history; stop archives series without rewriting history. Current link access is revalidated and unavailable references are redacted. No project task or goal actual is mutated by completing a personal task. The Delivery module owns its scheduler; optional Strategy links remain unavailable when that module is absent.

## Verification

- Test-first recurrence, timing, private task and optional-link regressions. Actual root SQLite and disposable PostgreSQL 17: 21 tests, 106 assertions each. Whole PHPStan zero, touched Pint pass, npm check 845 formatted and 433 lint.
- Builder's earlier full SQLite suite: 577 passed, 18 skipped; module dependency/index audit zero. Separate PostgreSQL scheduler processes resulted in 273 unique occurrences out of 273. Final narrow goal read test with 500 unrelated units stays under 12 queries. Independent review confirmed the boundary corrections.
- Exact hosted CI remains the merge gate.

## Remaining

No personal work routes/UI, reminders or external calendar delivery in this slice. My Work list/board, unified calendar, Google consent and outbox, browser evidence and production scheduler checks remain. No claims of external sync or actual deployment.

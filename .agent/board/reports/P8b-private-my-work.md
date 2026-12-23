# P8b — Personal tasks in My Work

## Delivered

Personal and authorized assigned project work share one My Work destination. Private tasks have list and board views, status/date filters, pagination, recurring and standalone creation, optional current project or owned goal link, and a goal-detail creation entry. Only the owner can read/edit the personal work, and assigned shared tasks remain scoped to the actual assignee. Shared controls, compact rows, localized status/date labels and short help tips preserve the application shell.

## Verification

- Reconstructed 23 source files after the cloud rollback and checked all recovered blob hashes. Preserved newer translation keys by merging 57 additive/changed keys per locale. Root actual SQLite and disposable PostgreSQL 17 each 23 tests, 206 assertions; whole PHPStan zero, touched Pint, npm check 854 formatted/437 lint, TypeScript and SSR build passed.
- Fresh synthetic local Chromium: English desktop created three daily occurrences, selected a real fixture project, persisted three rows, switched to board, completed exactly one row. French dark 390 mobile shows remaining tasks with no horizontal overflow and no page errors. No real project data or external requests.
- Independent review approved the reconstructed source; a hardening follow-up enforces JSON body and response headers, no-store detail, and bounded page offsets. Exact hosted checks and review of the follow-up remain required.

## Remaining

Calendar projection and view, personal reminders, Google consent and event synchronization, full recurrence/edit lifecycle acceptance and deployment gates remain. Completing a personal task does not change its linked project or objective. No live calendar connection or external delivery.

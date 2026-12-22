# P8 · Personal work and calendar

Added 22 December at the owner's direction. Extends the existing evaluation/strategy and M0–M6 release plan, not a replacement.

## Scope and goals

- A staff member can create and manage personal daily, weekly and monthly to-dos from My Work or an objective, optionally connecting an accessible project. Standalone tasks work without fake projects or another account.
- One personal list/board and a calendar with real dates, recurrence, reminders and clear overdue/completed states. Shared project tasks appear through their existing Delivery permissions; never copy shared tasks or silently change a project's task or strategic actual when a personal task is completed.
- Optional Google Calendar publishing and bounded two-way sync for the member's own linked occurrences, only after separate consent. The app works without Google.

## P8a — personal task domain

Use owner/organisation-scoped series and occurrences, optional project and contribution identifiers through existing module contracts, local due date, optional start/end time and pinned IANA timezone. Support standalone tasks and recurring daily/weekly/monthly interval/weekday/month-day/until or count. Explicit skip invalid month-days or last day. Unique series/local-occurrence date, owner/status/date indexes. Generate a bounded rolling horizon under locks, idempotently. Version updates; editing this occurrence versus future occurrences preserves completed history. No admin access to private notes by default. Recheck linked object permission and do not disclose revoked names.

## P8b — My Work

Reuse the shared shell, controls and board cards. List, Board and Calendar views, due today/upcoming/overdue, keyboard accessible moves, personal project/objective pickers and creation from the goal detail. Paginate server-side. Shared project cards use Delivery actions and policies; standalone records remain private. Three clicks or fewer to common work.

## P8c — unified calendar

Create a range-scoped viewer-aware calendar source contract rather than duplicating event data. Initially project tasks, own to-dos, permitted goal deadlines/check-ins and marketing events; add other modules through each source's scope. Month/week/agenda, 42-day range and paginated overflow. Only minimal authorized title/date/source link; no HR review narrative or private financial details. Existing fiscal/reporting calendars remain separate.

## P8d — Google Calendar

Use a separate per-organisation/per-member personal connection, never reuse organisation Google Drive consent. Explicit narrowly scoped OAuth with server-verified identity, session-bound single-use state/PKCE, encrypted tokens, revocable generation. Prefer an app-owned calendar and per-source publish choice, minimal data, no attendee invitations or whole-account event reading by default. Confirm exact provider scope and callback against official documentation before activation.

Transactional outbox and local-occurrence/provider event identity, stable idempotency key and remote etag/hash/local version, unique job key by connection generation/occurrence/version/operation. Retry 429/5xx and transient timeouts, refresh 401 once and report reconnect/403 clearly. Deterministic event identifiers to prevent duplicate writes. Only sync mapped app-owned events back; preserve both edits on a conflict and give explicit keep-local/use-remote decision. Remote deletion unlinks without completing a task. Disconnect revokes generation, cancels pending jobs and removes credentials; no unrequested external event deletion. Do not perform live provider delivery without real target consent.

## P8e — acceptance gates

SQLite and PostgreSQL: owner/tenant isolation, optional links and revoked scope, no fake project, task completion doesn't mutate goal/project, recurrence idempotency/concurrent generation and DST/date-only/month-end, edits preserve completed instances. Bounded query/payload at 25/500 entries. Fake HTTP OAuth replay and wrong identity/state/scope, 429/backoff, 401 refresh, retry duplicates, stale generation, etag conflict, remote deletion and disconnect; no real outbound calls in CI. Render and test real local flows on 1440 and 390 in EN/FR light/dark and keyboard, calendar overflows and empty/error states. No claim of live Google sync until separately authorized end-to-end provider test succeeds. Complete independent review, exact hosted checks and release gates.

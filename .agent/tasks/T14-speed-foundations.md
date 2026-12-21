# T14 · Speed foundations (brief)

Status: brief. The reviewer turns this into numbered steps when the task is next in line (after T03,
before T04). Read `02-architecture.md`, section "Speed and scale", first: this task brings the code
written before those rules up to them.

## Why

The app is a business system: almost all of its time is spent waiting for PostgreSQL. As
organisations add years of invoices, journal entries, payslips and media, these are what make pages
slow:

- missing indexes;
- one query per row;
- loading whole tables;
- slow work done while the person waits.

Fix them before statements (T04) and payroll (T07) add heavy pages.

## What was measured (21 Dec 2026, dev database `elcomware`)

- 602 foreign keys, **55 without a matching index**. Examples: `invoices (organization_id, account_id,
  project_id)`, `applications (organization_id, vacancy_id, stage_id)`, `media_grants`,
  `media_events`, `key_result_checkins (key_result_id)`, `delivery_records (change_id)`.
  The query that lists them is in step 1.
- **No queued work at all.** No class implements `ShouldQueue`. Portal invitations
  (`Modules/Portal/app/Http/Controllers/PortalController.php`, `notify(new SpaceInvitation…)`) send
  email inside the request.
- `.env` already uses Redis for the queue and the cache (`QUEUE_CONNECTION=redis`,
  `CACHE_STORE=redis`). Tests use `sync` and `array`.
- No `static` properties holding request data were found in `app/` or `Modules/`. Keep it that way.
- Lazy loading is not blocked, so one-query-per-row mistakes are silent today.

## Steps (outline)

1. **Index audit.**
    - Write `php artisan db:index-audit`, a read-only command. It lists foreign keys without a
      matching index, using the `pg_constraint`/`pg_index` query the reviewer used.
    - Add one additive migration per module with the missing indexes. Never edit old migrations.
    - Add indexes for each list's default filter and sort. Find them from the DataTable server
      queries in each controller.
    - The audit must print 0 at the end. Add it as check 11 in `06`.
2. **Find one-query-per-row.**
    - In `AppServiceProvider::boot()`, add
      `Model::preventLazyLoading(! app()->isProduction())`.
    - Run the whole test suite and the screenshot crawl of every workspace. Fix every lazy-loading
      error with `with()`/`load()`. Do not switch the guard off to make tests pass.
3. **Query budgets.**
    - Add a test per workspace overview and per main list that counts queries; the budget is about 30.
    - Fix pages over budget: `withCount`/`withSum`, fewer repeated lookups, and the cached people
      directory.
4. **Queues.**
    - Make every `Notification` queued.
    - Move exports, imports, media processing and outside calls into jobs on the queues `mail`,
      `exports` and `imports`.
    - Show "We are preparing your file" and tell the person when it is ready.
    - Make sure `php artisan dev` (or `composer dev`) also runs a queue worker in development.
      Document how to run workers in production: Supervisor or systemd, with `queue:work --tries=3`.
5. **Caching.**
    - List every cached value with its key, owner and the place that forgets it.
    - Every key starts with `org:{id}:` or `global:`.
    - Forget after commit.
    - Add a test per cache: change the data, then the page shows the new value.
6. **Ready for Octane.**
    - Search for `static` request state, singletons holding the user or organisation, `exit`/`die`,
      and `header()`. Fix what is found.
    - Add a Pest architecture test that fails on new static request state where that can be checked.
7. **Octane itself: waits for the owner.**
    - Running on Octane with FrankenPHP depends on where production will be hosted.
    - The builder writes the hosting needs (one long-running process, memory, how to restart after
      each deploy) in the report.
    - The builder sets `waiting-for-owner` and does not install it.

## Done when

- `db:index-audit` prints 0.
- Lazy loading is blocked outside production, and all tests pass.
- Each overview and list has a query-count test under budget.
- No email or file work runs inside a request.
- Every cache has an owner and a forget test.
- The report's "Speed" section is filled in.

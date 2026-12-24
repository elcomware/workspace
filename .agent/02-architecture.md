# 02 · Architecture

## Modules are islands

Each folder in `Modules/` is one business area. **A module never imports another module**: no PHP
`use Modules\Other\...`, no TypeScript import from `Modules/Other/...`, no CSS from another module.
`tests/Unit/ModuleIsolationTest.php` and `php scripts/agent/xmod.php` (must print `0 refs`) enforce it.

Keep local imports shallow. Use `@/` for shared JavaScript and TypeScript, `@styles/` for shared CSS, and `@Modules/<OwningModule>/resources/css/` for a module's own styles. Never use the last alias to import another module's resources. Aliases resolve to the same files during the client and SSR builds; they do not change bundling or dependency boundaries.

When module A needs data or an action from module B, use a **contract**:

1. Write an interface in `app/Contracts/<B's area>/`, with a `#[Bind(Null...::class)]` attribute
   pointing to a null implementation that returns empty results. The app then works even when B
   is switched off.
2. Write the null implementation next to it (`final class NullThing implements Thing`).
3. Implement the interface inside module B (`Modules/B/app/Services/Contracts/...`) and register it
   in B's service provider in the `public array $bindings = [ Interface::class => Implementation::class ]`
   array.
4. Module A type-hints the interface in a constructor. Laravel injects B's implementation.
5. Data passed across a contract uses small readonly classes (DTOs) defined in `app/Contracts/...`,
   never B's Eloquent models.

Good examples to copy:

- `app/Contracts/Delivery/AcceptedScope.php` + `NullAcceptedScope.php`
- `Modules/Delivery/app/Providers/DeliveryServiceProvider.php` (the `$bindings` array)
- `app/Contracts/Finance/ProjectExpenses.php` (Finance exposes data to Delivery)

## Backend layout inside a module

| Folder                 | What goes in it                                                       | Rule                                                                                                                |
| ---------------------- | --------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| `app/Http/Controllers` | One controller per screen area                                        | Thin: authorise, validate, call one Action or Query, return Inertia props or a redirect. No business logic          |
| `app/Http/Requests`    | Form request validation                                               | Validation messages in plain language                                                                               |
| `app/Actions`          | One class per thing a user does (`PostJournalEntry`, `IssueInvoices`) | A `handle()` method; wrap writes in `DB::transaction`; write to the audit trail (`App\Contracts\Access\AuditTrail`) |
| `app/Services`         | Read models and calculations (`FinanceDashboardData`)                 | Return arrays/DTOs ready for the page; no HTTP                                                                      |
| `app/Policies`         | Who may do what                                                       | Every write is authorised. Example: `Modules/Strategy/app/Policies/StrategyPolicy.php`                              |
| `app/Models`           | Eloquent models                                                       | Always scoped by `organization_id`                                                                                  |
| `database/migrations`  | Schema changes                                                        | Additive only                                                                                                       |
| `database/seeders`     | Realistic demo data                                                   | Idempotent: running twice creates no duplicates                                                                     |
| `tests/Feature`        | Pest tests (file names end in `Test.php`)                             | Cover rules, permissions and isolation                                                                              |

Good example of an Action: `Modules/Finance/app/Actions/PostJournalEntry.php` (validates double entry,
locks the period, posts in a transaction, audits).

## Data rules

- **Multi-tenant**: every business table has `organization_id`, a unique key on
  `(organization_id, id)`, and foreign keys that include `organization_id`
  (`$table->foreign(['organization_id', 'x_id'])->references(['organization_id', 'id'])->on('xs')`).
  This makes it impossible to link records of two organisations. Copy this pattern in every new table.
- **Money**: `decimal(20, 4)` columns. In PHP do money arithmetic with `bcadd`/`bcsub`/`bcmul`/`bccomp`
  on strings (bcmath is installed), never with floats. In TypeScript only display money; never sum
  money for anything that is saved.
- **Dates**: `date` for calendar dates, `timestampTz` for moments.
- **Effective dating**: values that change over time by law or policy (tax rates, payroll rules,
  account plans) get `effective_from` and nullable `effective_to`. Never overwrite a past value;
  add a new dated row.
- **Status values**: guarded by a PostgreSQL `CHECK` constraint listing the allowed values (see
  existing migrations, for example `ledger_accounts_category_side_check`).
- **Deleting**: business records are archived (`archived_at`) or reversed, not deleted. Posted
  accounting entries are never edited or deleted: they are reversed by a new entry.
- **Audit**: every create, change, approval, posting and reversal is written to the audit trail.
- **Reference numbers** (project codes, invoice, receipt, payslip, employee and client numbers…)
  come only from `App\Contracts\Numbering\ReferenceNumbers::next()`, called inside the transaction
  that saves the record (task T02 builds it). Never count rows, never use the database id, never
  let people type them. Once assigned, a reference never changes.

## Speed and scale

These rules apply to every task from now on. Task T14 fixes the code written before them.

**Indexes.** PostgreSQL does not index foreign keys by itself. In every migration:

- Add an index for every foreign key, with `organization_id` first:
  `$table->index(['organization_id', 'project_id'])`.
- Add an index that matches each list's default filter and sort. For example, a list of open invoices
  sorted by due date needs `$table->index(['organization_id', 'status', 'due_on'])`.
- For "only one active row" rules use a partial unique index (`->where(...)` in a raw statement), as
  the primary legal entity does.
- Search over text uses an index made for it (`pg_trgm` GIN), never `ILIKE '%…%'` on a big table
  with no index.
- Never add an index you cannot name a query for.

**Queries.**

- Load relations with `with()` / `load()`. Never touch a relation inside a loop without loading it
  first: that is the "N+1" mistake (one query per row).
- Lists are paged on the server: the shared DataTable in server mode, `paginate()` or `cursorPaginate()`.
  Never send a whole table to the page.
- Totals and counts are computed in the database (`sum`, `count`, `withSum`, `withCount`), not by
  loading rows into PHP.
- Select only the columns the page shows when a table has wide columns (text bodies, JSON).
- A page should run at most about 30 queries. Write a test that checks the number for every list or
  overview you build (`DB::enableQueryLog()`, then `expect(count(DB::getQueryLog()))->toBeLessThan(30)`).

**Queues: slow work never runs while the person waits.**

- These always go to a queued job (`implements ShouldQueue`), never inside the request:
    - email and other notifications (`Notification` classes implement `ShouldQueue`);
    - PDF and Excel exports, statements and payslip batches;
    - imports (bank statements, CSV);
    - media processing (thumbnails, conversions);
    - calls to outside services;
    - anything over a few hundred rows.
- The page answers at once ("We are preparing your file") and shows the result when the job ends,
  through a notification or a live update (Reverb).
- Jobs must be safe to run twice (check state before acting), set `$tries` and `$backoff`, and take
  ids, not whole models with loaded relations.
- Queues: `default`, `mail`, `exports`, `imports`. Tests run jobs at once (`QUEUE_CONNECTION=sync` in
  `phpunit.xml`); also test the job class on its own.

**Caching.**

- Cache only data that is read often and changes rarely: country packs, chart of accounts, settings,
  the people directory, permission lists. Use `Cache::remember()` or `Cache::flexible()`.
- Every cache key starts with the organisation:
  `"org:{$organizationId}:people-directory"`. Global reference data uses `"global:…"`.
- Every cache entry has a clear owner that forgets it when the data changes, in the same action that
  saves the change (`Cache::forget(...)` after the transaction commits: `DB::afterCommit`).
- Never cache money totals, balances, or anything a person just changed and expects to see.
- Never cache a whole page response for signed-in users.

**Ready for Octane (keeping the app in memory between requests).** The app may later run on Laravel
Octane with FrankenPHP, where one PHP process serves many requests. Write code that works there today:

- No `static` properties that hold request data (current user, organisation, locale). Pass them in
  or read them from the request.
- Singletons bound in a provider must not keep request data. Use `scoped()` for anything per request.
- Never store the request, the user or the config inside a long-lived object's constructor.
- No `exit`, `die` or `header()` calls. Return responses.

## Frontend layout inside a module

- One Inertia page per workspace: `Modules/<Name>/resources/js/Pages/<name>/index.tsx`. It only reads
  the URL state and renders the workspace layout and the current section.
- One component file per section or panel in `Modules/<Name>/resources/js/Components/<name>/`.
  **No file over about 400 lines.** Split before you grow past that.
- Shared types for the module in one `types.ts`.
- State that matters for sharing a link (section, sub-view, filters, selected record) lives in the
  URL query string.
- Module CSS in `Modules/<Name>/resources/css/<name>.css`, prefixed with a short module prefix, using
  only tokens (see 03).

## Permissions

Use `App\Contracts\Access\AccessControl` (`hasPermission($user, $organization, 'area.action')`).
Hide actions the user may not perform, and also refuse them on the server. Never rely on hiding alone.

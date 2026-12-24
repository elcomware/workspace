# T02b · Delivery projects and support tickets get reference numbers

Lane: `board/lanes/opencode/`. Backend only, plus tests. Small and exact.

T02 built the numbering service: `App\Contracts\Numbering\ReferenceNumbers`, with `next()` called
inside the transaction that saves the record. Read `.agent/board/reports/T02.md`, "Questions and
gaps", first. It lists the exact lines. Follow "Lean work" in `board/README.md`.

## Steps

1. **Client short code through a contract.**
    - Delivery must not read the Sales tables. Add a method to the existing
      `App\Contracts\Sales\ClientAccounts` contract (or the Sales client contract that exists):
      `shortCode(int $organizationId, int $accountId): ?string`.
    - Implement it in Sales and its Null implementation.
    - Add a test.
2. **New projects from the board.**
    - In `Modules/Delivery/app/Http/Controllers/DeliveryBoardController.php`, about lines 57–61,
      replace the `count() + 1` code and the "X" suffix with
      `app(ReferenceNumbers::class)->next($organization->id, 'project', now()->toDateString(), null, $shortCode)`
      inside the `DB::transaction` that creates the project.
    - If the client has no short code, use the scheme's fallback as the service defines it. Read
      `DatabaseReferenceNumbers` to see how; do not invent one.
3. **Projects from a signed contract.**
    - In `Modules/Delivery/app/Services/Contracts/DeliveryProjectIntake.php`, about line 45, replace
      `'CTR-'.$brief->contractId` with the same `next('project', …)` call, using the short code of
      `$brief->accountId`.
4. **Support tickets.**
    - Add an additive migration in Support: `tickets.reference`, nullable string, unique with
      `organization_id`.
    - In `Modules/Support/app/Actions/CreateTicket.php`, about line 46, inside the existing
      transaction, set `'reference' => app(ReferenceNumbers::class)->next($organization->id, 'support_ticket', now()->toDateString())`.
    - In `config/numbering.php`, add the `source` for `support_ticket` (table `tickets`, column
      `reference`, backfill true).
    - Run `php artisan migrate` and then `php artisan numbering:sync-counters` on `elcomware`.
5. **Show the ticket reference** where tickets are listed or opened, staff and client side, as quiet
   text before the title. Only add the text; change nothing else on those screens.
6. **Tests:**
    - a board project gets `LOM-02` style codes, with the client's code and the next number;
    - a project from a contract gets the same;
    - two tickets get `SUP-00001` and `SUP-00002`;
    - a failed save does not use up a number.

Do not touch: `Modules/Finance/` (another builder), `resources/js/components/workspace/` (the
sidebar is being rebuilt), `resources/js/components/design-system/`.

## Finish

- Run the ten checks once, at the end, on the whole repository (fresh install too, because there
  is a migration).
- Take 2 screenshots: the staff support inbox and the client support list, at 1440 light.
- Write the report to `board/lanes/opencode/reports/T02b.md`.
- Post your "ready" message and set the state.
- End your session.

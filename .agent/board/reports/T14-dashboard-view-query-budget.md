# T14 · Dashboard active-view query budget

## What I did

The three Dashboard views previously ran the same queries. The server now selects the view: My work keeps member identity, permissions, picker and portfolio, but omits the unrelated overview scorecard, pipeline, daily priority feed and desk counts. Private notebook uses only personal note queries and the normal shell data; no full organisation dashboard read model is produced. Overview and My work no longer send private note content. A member without an organisation still gets the original notebook fallback. TypeScript models reflect the view shapes. No new access rules, mutation logic, persistent cache or migration.

## Checks

Before the cloud checkout was lost, the implementation passed 276 Pest tests with 3,606 assertions and one skip, TypeScript, client/SSR builds, PHPStan, Pint, module isolation, token audit and formatting/lint. Six dashboard tests passed with 95 assertions, including separate account notes and no-organisation fallback.

The source changes were reconstructed from the recorded implementation against the latest main after the development environment reset. These previous measurements and checks describe the pre-reset implementation, not an exact-commit test of this reconstructed branch. The exact hosted checks and independent review are required before merge.

## Screenshots and browser

The pre-reset implementation was tested in actual 1440-wide Chromium with seeded PostgreSQL: director Overview, sidebar My work, owner's real task editor, private notebook save and reload. At 390 all three screens rendered without viewport overflow. A synthetic volunteer saw Assigned to me without manager task creation and did not see the other user's note. Six screenshots were inspected. No UI redesign or broader authorisation claim. The local screenshots and checkout were lost in the environment reset; the tested behavior is being restored, not represented as a fresh exact-head browser run.

## Self-review

Existing sidebar route selections and task interactions are full Inertia visits. My work still has fields TaskEditor and Assignments require. Notebook's personal notes remain scoped by authenticated user. Overview retains existing figures. No changes to shared shell authorisation.

## Data

Synthetic users, notes and organisation only. No real records edited.

## Speed

Before the reset, same synthetic authenticated PostgreSQL requests all returned HTTP 200. Dashboard overview: 62 to 60 queries. My work: 62 to 17. Private notebook: 62 to 11. Query counts are not a production latency promise.

## Questions and gaps

Re-establish exact-head browser and query evidence as a separate verification gate. Overview still needs query optimisation. Default list indexes, lazy loading, queues and cache invalidation remain. Private notebook direct route works but is not yet a dedicated sidebar peer.

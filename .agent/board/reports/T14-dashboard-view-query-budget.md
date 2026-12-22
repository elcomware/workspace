# T14 · Dashboard active-view query budget

## What I did

The three Dashboard views previously ran the same queries. The server now selects the view: My work keeps member identity, permissions, picker and portfolio, but omits the unrelated overview scorecard, pipeline, daily priority feed and desk counts. Private notebook uses only personal note queries and the normal shell data; no full organisation dashboard read model is produced. Overview and My work no longer send private note content. A member without an organisation still gets the original notebook fallback. TypeScript models reflect the view shapes. No new access rules, mutation logic, persistent cache or migration.

## Checks

Before the cloud checkout was lost, the implementation passed 276 Pest tests with 3,606 assertions and one skip, TypeScript, client/SSR builds, PHPStan, Pint, module isolation, token audit and formatting/lint. Six dashboard tests passed with 95 assertions, including separate account notes and no-organisation fallback.

The cloud checkout reset before the first push. The recorded source changes were reconstructed, then their exact source was fetched and verified again. At source head `c792719520d38cff5c15d787ae576de7ae30e8aa`, fresh local full checks passed: 276 Pest tests, 3,606 assertions and one skip; TypeScript; 537 formatted files and 367 linted with no warnings; PHPStan zero errors; Pint; module isolation zero references; token audit `TOTAL {}`; both client and SSR builds. Initial local test run overlapped the fresh Vite build, so four auth screens reported an absent manifest. The full suite was rerun after build completion and passed. Exact hosted CI run 51025805339 also passed. Independent source review found no blocker.

## Screenshots and browser

The pre-reset implementation was tested in actual 1440-wide Chromium with seeded PostgreSQL: director Overview, sidebar My work, owner's real task editor, private notebook save and reload. At 390 all three screens rendered without viewport overflow. A synthetic volunteer saw Assigned to me without manager task creation and did not see the other user's note. Six screenshots were inspected. No UI redesign or broader authorisation claim. The first local screenshots were lost in the reset. All workflows were repeated on the rebuilt exact source head `c792719`, passed again, and six fresh screenshots were inspected and saved in the private verification archive `Workspace-Dashboard-Verification-20261222.zip`. The browser reported no owner JavaScript errors. The source working tree matched the exact fetched GitHub commit after the test.

## Self-review

Existing sidebar route selections and task interactions are full Inertia visits. My work still has fields TaskEditor and Assignments require. Notebook's personal notes remain scoped by authenticated user. Overview retains existing figures. No changes to shared shell authorisation.

## Data

Synthetic users, notes and organisation only. No real records edited.

## Speed

Before the reset, same synthetic authenticated PostgreSQL requests all returned HTTP 200. Dashboard overview: 62 to 60 queries. My work: 62 to 17. Private notebook: 62 to 11. The rebuilt exact source returned HTTP 200 with 60, 17 and 11 statements respectively, independently reproducing the after counts. Query counts are not a production latency promise.

## Questions and gaps

Exact-head browser and query evidence is re-established. Overview still needs query optimisation. Default list indexes, lazy loading, queues and cache invalidation remain. Private notebook direct route works but is not yet a dedicated sidebar peer.

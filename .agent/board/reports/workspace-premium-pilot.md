# Premium interface pilot

## What I did

Adapted the approved concepts into a shared application design system and real workflows. `DESIGN.md` is the living design reference. The existing brand files, controls and business data remain canonical.

- Shared signed-in shell: quiet paper surfaces, neutral cuts, gold active-nav marker, clearer heading hierarchy; public site unaffected. Finance peers declare their own page heading so mobile does not repeat titles.
- Dashboard: four real linked KPI tiles, actionable daily priorities above supporting delivery/strategy panels; responsive Priorities/Insights views, accessible charts and translated captions/counts.
- Finance: entity-scoped context, actual balances and attention records, accessible cash-flow data disclosure, filterable recent postings and existing deep links.
- People: real initials or existing media avatars, selected directory summary and profile link with desktop split/mobile focus return. Team and Manager remain available through Columns. An existing null-manager affordance now requires a linked employee before showing performance-review actions.

## Checks

| Check                    | Command                                            | Observed output                                                                                                |
| ------------------------ | -------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Pest                     | `php vendor/bin/pest --parallel --processes=2`     | `{"tool":"pest","result":"passed","tests":286,"passed":285,"assertions":3758,"duration_ms":35267,"skipped":1}` |
| TypeScript               | `npm run types:check`                              | exit 0                                                                                                         |
| PHPStan                  | `php vendor/bin/phpstan analyse --memory-limit=2G` | `{"tool":"phpstan","result":"passed","errors":0}`                                                              |
| Pint                     | `php vendor/bin/pint --test`                       | `{"tool":"pint","result":"passed"}`                                                                            |
| Format/lint              | `npm run check`                                    | `pass: All 544 files are correctly formatted`; 367 files, no warnings or lint errors                           |
| Module boundaries        | `php scripts/agent/xmod.php`                       | `0 refs`                                                                                                       |
| Tokens                   | `python3 scripts/agent/tokenize.py`                | `TOTAL {} dry run`                                                                                             |
| Media                    | `php artisan media:doctor`                         | `Media storage is healthy.` in clean isolated schema                                                           |
| Fresh install            | `php artisan migrate --seed --no-interaction`      | completed, seeded actual demo                                                                                  |
| Owner database migration | not run                                            | no migrations or seed changes; owner database untouched                                                        |
| Foreign keys             | `php artisan db:index-audit`                       | `Missing foreign-key indexes: 0`                                                                               |
| Frontend & SSR           | `npm run build:ssr`                                | both builds completed, exit 0                                                                                  |

Browser: actual Chromium against disposable PostgreSQL with seeded demo data. Twenty renders across Dashboard, Finance, People, Settings and Publishing at 1440, 1024, 390 and 320px, one selected navigation item and zero viewport overflow. Dark English dashboard / French dark phone pilots. Actual Dashboard overdue/all/show-all filters; Finance monthly disclosure, search/reset and journal link; People non-first selection, mobile focus and return, profile route; client portal desktop and phone; volunteer did not see inappropriate per-record review/employment actions. Public website rendered without workspace scope. Clean-schema media health was checked after a reused scratch schema correctly identified leftover synthetic media; no owner data changed.

## Screenshots

Actual browser proofs (not generated mockups): Dashboard, Finance, People, Settings, Publishing at four sizes; People selected member; Dashboard dark desktop and three French dark mobile pilots; client portal desktop/phone. Retained as private QA evidence with screenshots and logs.

## Self-review against the guide

Uses existing shared controls, palette, panels, DataTable and formatters. No new authorization or financial calculations. Avoided duplicated workspace menus. No fake metrics, invented portraits or additional dependencies. Independent source review found the existing null-manager UI condition and noted the shared skin also affects the client shell; addressed the former and checked real client light renders.

## Data

No migrations or seed changes. Scratch PostgreSQL / disposable fictional seed only; no owner database, external email, public deploy or real account used.

## Speed

No new server query or write path; UI reorganizes existing payloads. The broader production query/load audit and the full 49-screen visual rollout remain separate.

## Questions and gaps

This is not the full premium rollout. Verify multiple-entity finance switching in a multi-entity fixture, all other workspace-specific screens, deeper localized dynamic captions and Document Studio templates/actual print/PDF separately. The owner requested brighter purposeful colour accents; adhere to contrast, canonical brand and semantic palette during the follow-up. No production readiness claim.

## What I did

Shared the owner-approved dark translucent backdrop and chiseled dialog frame across staff/client native and Radix dialogs and sheets. Existing form contents and specialized widths remain feature-owned.

- Imported `resources/css/design-system/dialog-standard.css` once in `resources/css/app.css`.
- Added a controlled native `NativeModalFrame` adapter in the shared design system. Native top-layer modality makes the page inert, confines focus, handles Escape and restores the opening focus. Dismissal remains the caller's decision; a backdrop pointer down and click are both required.
- Migrated existing role-only Strategy plan, objective, KPI CSV import, cause/effect link, initiative and review dialogs and the Access entity archive confirmation to the adapter. No form submission, data, authorization or validation changes.
- The DataTable action menu remains a menu, and non-modal filter popovers and full-screen editing experiences remain distinct. Public privacy/front layouts keep their own geometry. Media, finance, payroll, publishing, calendar, task and client native dialogs receive the common scrim and surface without replacing their existing close or dirty guards.
- Added the targeted regression script `scripts/agent/shared-dialog-standard.test.mjs`.

## Checks

| Check                      | Command                                                                                                   | Real final output                                                                                                                                                  |
| -------------------------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Pest                       | `vendor/bin/pest --parallel`                                                                              | Not run locally: PHP and vendor unavailable.                                                                                                                       |
| TypeScript                 | `npm run types:check`                                                                                     | Exit 2: TS2307 cannot find generated Wayfinder modules (e.g. `@/routes/media`). No errors reported in changed files; hosted generated-route gate remains required. |
| PHPStan                    | `vendor/bin/phpstan analyse --memory-limit=2G`                                                            | Not run locally: PHP and vendor unavailable.                                                                                                                       |
| Pint                       | `vendor/bin/pint --test`                                                                                  | Not run locally: PHP and vendor unavailable.                                                                                                                       |
| Scoped frontend            | `vp check --fix <changed TSX/CSS>`                                                                        | pass: Found no warnings or lint errors in 8 files.                                                                                                                 |
| Module boundary            | `php scripts/agent/xmod.php`                                                                              | Not run locally: PHP unavailable.                                                                                                                                  |
| Tokens                     | `python3 scripts/agent/tokenize.py resources/css/app.css resources/css/design-system/dialog-standard.css` | TOTAL {} dry run                                                                                                                                                   |
| Media doctor               | `php artisan media:doctor`                                                                                | Not run locally: PHP unavailable.                                                                                                                                  |
| Fresh install              | scratch database only                                                                                     | Not run locally: PHP and vendor unavailable.                                                                                                                       |
| Migration                  | `php artisan migrate`                                                                                     | Not run; owner database untouched.                                                                                                                                 |
| Index audit                | `php artisan db:index-audit`                                                                              | Not run locally: PHP unavailable.                                                                                                                                  |
| Focused source regressions | `node --test scripts/agent/shared-dialog-standard.test.mjs`                                               | tests 3; pass 3; fail 0                                                                                                                                            |
| Whole frontend             | `npm run check`                                                                                           | pass: All 1242 files are correctly formatted; pass: Found no warnings or lint errors in 521 files.                                                                 |
| Whitespace                 | `git diff --check`                                                                                        | No output; exit 0.                                                                                                                                                 |

## Screenshots

Not yet verified. A synthetic browser fixture imports the real adapter, shared theme and Radix components and exercises desktop/phone, English/French and light/dark. Chromium launch failed: `exec: /usr/lib/chromium/chromium: not found`. The fixture is kept outside the branch. It is not a substitute for full app verification.

## Self-review against the guide

No cross-module imports, new visible untranslated text or new custom control style. Existing Strategy forms still contain old language strings; this task does not alter their content. Existing full-screen editing/popovers and DataTable action menus are deliberately not converted into form dialogs. Public privacy/front layouts retain their independently approved geometry. Native form and Radix widths are unchanged except narrow-viewport constraints.

## Data

No migrations, seeder changes, database calls or owner data.

## Speed

No queries, indexes, queues or caches. Native top-layer overlay replaces seven bespoke wrappers.

## Questions and gaps

Exact hosted CI and real-browser rendering/keyboard regression remain required before ready-for-review. No merge or deployment requested in this checkpoint.

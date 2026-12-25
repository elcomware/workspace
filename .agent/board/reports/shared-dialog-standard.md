## What I did

Shared the owner-approved dark translucent backdrop and chiseled dialog frame across staff/client native and Radix dialogs and sheets. Existing form contents and specialized widths remain feature-owned.

- Imported `resources/css/design-system/dialog-standard.css` once in `resources/css/app.css`. Follow-up owner review requested warmer cream rather than white; shared frame now mixes existing canvas/chip tokens, muted header/footer use chip, controls use field/canvas blend. Native, Radix dialog and sheet have identical material and the 65% dark backdrop is unchanged. Dark mode retains existing dark surface/field and matching muted chrome. Public privacy/front geometry and menu/popover exclusions remain.
- Added a controlled native `NativeModalFrame` adapter in the shared design system. Native top-layer modality makes the page inert, confines focus, handles Escape and restores the opening focus. Dismissal remains the caller's decision; a backdrop pointer down and click are both required.
- Migrated existing role-only Strategy plan, objective, KPI CSV import, cause/effect link, initiative and review dialogs and the Access entity archive confirmation to the adapter. No form submission, data, authorization or validation changes. Added semantic heading icons and localized the existing plan/objective modal labels through canonical EN/FR catalogue fragments. The plan close controls remain disabled during its pending save.
- The DataTable action menu remains a menu, and non-modal filter popovers and full-screen editing experiences remain distinct. Public privacy/front layouts keep their own geometry. Media, finance, payroll, publishing, calendar, task and client native dialogs receive the common scrim and surface without replacing their existing close or dirty guards.
- Added the targeted regression script `scripts/agent/shared-dialog-standard.test.mjs`.

## Checks

| Check                      | Command                                                                                                   | Real final output                                                                                                                                 |
| -------------------------- | --------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| Pest                       | `vendor/bin/pest --parallel`                                                                              | Not run locally: scratch runtime has production-only vendor; dev tools unavailable.                                                               |
| TypeScript                 | `npm run types:check`                                                                                     | Initial missing generated routes resolved by generating Wayfinder in the scratch checkout. Exit 0, no TypeScript errors.                          |
| PHPStan                    | `vendor/bin/phpstan analyse --memory-limit=2G`                                                            | Not run locally: scratch runtime has production-only vendor; dev tools unavailable.                                                               |
| Pint                       | `vendor/bin/pint --test`                                                                                  | Not run locally: scratch runtime has production-only vendor; dev tools unavailable.                                                               |
| Scoped frontend            | `vp check --fix <changed TSX/CSS>`                                                                        | pass: Found no warnings or lint errors in 8 files.                                                                                                |
| Module boundary            | `php scripts/agent/xmod.php`                                                                              | 0 refs                                                                                                                                            |
| Tokens                     | `python3 scripts/agent/tokenize.py resources/css/app.css resources/css/design-system/dialog-standard.css` | TOTAL {} dry run                                                                                                                                  |
| Media doctor               | `php artisan media:doctor`                                                                                | Media storage is healthy.                                                                                                                         |
| Fresh install              | scratch database only                                                                                     | Scratch SQLite migrations and Strategy seed completed; unrelated Delivery PlanSeeder strict lazy-loading warning. PostgreSQL fresh-check not run. |
| Migration                  | `php artisan migrate`                                                                                     | Not run; owner database untouched.                                                                                                                |
| Index audit                | `php artisan db:index-audit`                                                                              | Not run locally: PostgreSQL unavailable.                                                                                                          |
| Focused source regressions | `node --test scripts/agent/shared-dialog-standard.test.mjs`                                               | tests 3; pass 3; fail 0                                                                                                                           |
| Build                      | `npm run build`                                                                                           | 3500 modules transformed, built in 4.06s.                                                                                                         |
| Catalogue                  | `php scripts/agent/build-translation-catalogues.php --check`                                              | 5715 keys per locale; Translation catalogues are consistent.                                                                                      |
| Whole frontend             | `npm run check`                                                                                           | pass: All 1242 files are correctly formatted; pass: Found no warnings or lint errors in 521 files.                                                |
| Whitespace                 | `git diff --check`                                                                                        | No output; exit 0.                                                                                                                                |

## Screenshots

Actual authenticated objective modal verified in isolated seeded Laravel (SQLite) at 390, 1180 and 1440 px, English/French and light/dark: 12 views, native modality, exact 65% obsidian scrim, no horizontal overflow, keyboard focus confinement and restoration, no page errors. Title, submit label and icon asserted in both languages. A separate real React fixture verified native/Radix/sheet rendering across 24 views, including backdrop pointer dismissal, Escape, busy guard and inert background. This fixture does not represent full feature-specific workflows. Final cream follow-up repeated all 12 actual and 24 fixture views. Real authenticated light frame computed sRGB (.939608, .926275, .896471), header rgb(238,233,223), field sRGB (.973529,.963922,.942941); dark frame rgb(25,34,45), field rgb(17,25,34). Every true modal retained exact obsidian alpha .65, no overflow/errors, focus restore and backdrop/guard checks. Desktop synthetic logo load was asserted after standard scratch storage:link. Evidence lives outside the repository.

## Self-review against the guide

No cross-module imports, new visible untranslated text or new custom control style. The two previously English-only plan/objective forms now use canonical EN/FR translations; authored data labels remain unchanged except standard named perspectives already localized elsewhere. Existing full-screen editing/popovers and DataTable action menus are deliberately not converted into form dialogs. Public privacy/front layouts retain their independently approved geometry. Native form and Radix widths are unchanged except narrow-viewport constraints.

## Data

No migrations, seeder changes, database calls or owner data.

## Speed

No queries, indexes, queues or caches. Native top-layer overlay replaces seven bespoke wrappers.

## Questions and gaps

Exact hosted CI remains required; other feature-specific modal workflows were not all run. No user data was changed. No merge or deployment requested in this checkpoint.

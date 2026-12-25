## What I did

Implemented the approved company B4W scorecard, annual measurement rules and prepared correction review layouts using real authorized data. The new CSS is local to B4W screens, and the shared TabList/Button/HelpTip components provide actual navigation and controls. No server scoring, rules, permissions, precision, data model or publication operation changed.

- `b4w-company-scorecard.tsx`: decision-first four score tiles, real assessment coverage and policy, compact same-year comparison, normalized pillar and indicator drilldown, connected shared domain/function attribution tabs, correction form and publication history. Explicit incomplete measurements remain unknown rather than zero; complete attribution details are available in help tips, incomplete data stays explicit. During prepared review the UI suppresses stale published comparison, retains reason validation and the existing issue/cancel endpoints.
- `b4w-company-rules.tsx`: shared attached pillar tabs and compact measurement, bilingual label, pinned indicator, exact weight, domain/function, coverage and save controls.
- `b4w-premium.css`: cream/chiseled/light and dark responsive decision desk with matching pillar colors, no module dependencies.
- `scripts/agent/b4w-premium-review.test.mjs`: three source regression checks (projection, reviewed publication, exact rules).

## Checks

| Check                      | Command                                                                            | Real final output                                                                                  |
| -------------------------- | ---------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| Pest                       | `vendor/bin/pest --parallel`                                                       | Not run locally: production-only vendor, dev tools unavailable. Hosted CI required.                |
| TypeScript                 | `npm run types:check`                                                              | Exit 0, no TypeScript errors.                                                                      |
| PHPStan                    | `vendor/bin/phpstan analyse --memory-limit=2G`                                     | Not run locally: production-only vendor.                                                           |
| Pint                       | `vendor/bin/pint --test`                                                           | Not run locally: production-only vendor.                                                           |
| Whole frontend             | `npm run check`                                                                    | pass: All 1241 files are correctly formatted; pass: Found no warnings or lint errors in 520 files. |
| Module boundary            | `php scripts/agent/xmod.php`                                                       | 0 refs                                                                                             |
| Tokens                     | `python3 scripts/agent/tokenize.py Modules/Strategy/resources/css/b4w-premium.css` | TOTAL {} dry run                                                                                   |
| Media doctor               | `php artisan media:doctor`                                                         | Media storage is healthy.                                                                          |
| Fresh install              | scratch SQLite copied from isolated seeded review                                  | No schema changes; fresh PostgreSQL check not run locally.                                         |
| Migration                  | `php artisan migrate`                                                              | No migrations added, owner database untouched.                                                     |
| Index audit                | `php artisan db:index-audit`                                                       | Not run locally: PostgreSQL unavailable.                                                           |
| Focused source regressions | `node --test scripts/agent/b4w-premium-review.test.mjs`                            | tests 3; pass 3; fail 0                                                                            |
| Build                      | `npm run build`                                                                    | built in 3.40s                                                                                     |
| Golden fixture             | Actual B4W services and authenticated browser                                      | 36 views, score 3.15/5, attainment 2/5; 0 errors and no viewport overflow.                         |
| Live evidence states       | Actual scratch measurements and authenticated browser                              | zero: 0.00 / 5; unknown: —; published revision 4 remains 3.15/5.                                   |

## Screenshots

Actual authenticated local Laravel/SQLite golden fixture, not generated mockups: published scorecard, prepared correction review, rule editor, 390/1180/1440 × EN/FR × light/dark = 36 views. Separate actual unknown/zero views. Browser checked real keyboard tabs, expandable indicator details, prepared correction with reason validation and cancel (no additional publication), exact 99% invalid / 100% valid rule weight, no horizontal viewport overflow or JavaScript errors. Golden fixture uses closed reporting year 2025 instead of 2026 so the genuine review endpoint is available on the current December 2026 clock. Seeded synthetic logo renders. Screenshots and runnable scratch-only evidence are outside source in Library.

## Self-review against the guide

Real shared controls and existing translations only. Existing shared TabList base is used; the separate common angled-tab lane provides its updated visual once merged. Current values and ownership rules remain untouched; no fictional trends, dates, grades or claims added. Responsive tables retain actual values, including a visible unknown state and no configured indicators. No other Strategy or contributions code changed.

## Data

No migrations or seeders changed. Synthetic fixture used actual company rule/version/policy/review/publication services; no real accounts or owner database. Synthetic live Purpose was set to genuine zero and then removed for proof; immutable publication 4 remained exactly 3.15/5.

## Speed

No new queries, caches, external requests, or indexes. Existing server projection and bounded data remain unchanged.

## Questions and gaps

Hosted exact final CI remains required; no production deployment. Browser exercise does not attempt to change real rules or issue production results.

## What I did

Added a read-only Configuration reviews panel to Team access for already-visible protected approvals. It exposes only the setting kind, exact version ID, entity-bound target and existing review status. One link opens the exact tax or payroll version in its existing workspace. The generic queue stays nonmutating and the record must still pass its existing exact GET and decision authorization.

- Backend: `app/Support/FinancialConfigurationReviewLinks.php` and `Modules/Access/app/Queries/AccessDashboardData.php` filter from already authorized approval IDs, confirm stored purpose/binding and tenant, and return only typed IDs for permitted modules.
- UI: Access `ProtectedConfigurationReviews.tsx`, `SettingsDesk.tsx`, `settings.css`, `Components/types.ts` and `Pages/access/index.tsx`; Finance page `Pages/finance/index.tsx` (review-only hunks) and `InvoiceTaxEstimate.tsx`; Payroll `EstimateDesk.tsx`; shared `FinancialConfigurationReview.tsx` and `lib/configuration-review-target.ts`. Four additive catalog labels in English/French.
- Regression: `tests/Feature/Workspace/Governance/FinancialConfigurationReviewLinkTest.php`.

## Checks

- Full TypeScript `npm run types:check`: passed. Scoped PHPStan: 0 errors, Pint passed.
- Disposable SQLite: 1 test / 104 assertions. Disposable PostgreSQL: related governance and Access suites, 6 tests / 311 assertions. Assertions cover scoped non-admin requester, assigned reviewer, admin, unrelated manager, foreign tenant, suspended account, invalid protected binding and both histories exceeding the limit.
- Actual compiled Chromium in production mode with fictional fixture: both 100-item histories omitted the old protected version; one click on each Team access row opened the correct old snapshot. Back/Forward fetched it afresh, dismissal removed only the review parameter. Requester had no decision controls, unrelated manager no panel, ordinary direct GET 403. French dark at 390px without overflow or errors, plus desktop 1440px.
- Build 57320 passed with scoped UI and locale changes. No claim of actual production deployment or non-Chromium verification.

## Screenshots

- `protected-team-access-owner-1440.png`: read-only compact review list in the existing team screen.
- `protected-team-access-fr-390.png`: same section, French dark.
- `tax-exact-offlist-fr-390.png` and `payroll-exact-offlist-fr-390.png`: the two exact old snapshots opened directly.

## Self-review against the guide

No new navigation item, generic approval controls, security token, reviewer identity or confidential source is projected to the list. The direct target is a same-workspace Inertia link; scoped authorization remains in the exact review service. An invalid target cannot resolve through a same-title/nearby-version fallback.

## Data

No schema change or owner data touched. Browser fixture used fictional old review/figures in a disposable SQLite database; no review decision or messaging performed by this browser proof. PostgreSQL fixtures were disposable.

## Speed

No additional lookup when no visible protected approval exists. For eligible visible IDs only, lookup is bounded and batched per installed permitted module; no history hydration. Existing 50-item approval and 100-item history caps remain unchanged.

## Questions and gaps

This does not create notifications or an all-time approvals inbox. Recorded internal approvals are not legal certification or production activation.

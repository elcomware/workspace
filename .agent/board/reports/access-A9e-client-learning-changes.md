# Access A9e — independent client learning access changes

## What I did

- Added separate client-learning suspend, resume and revoke permissions, migrated only existing concrete Access administrators, and preserved the existing Learning administration route and domain transition.
- The account register checks the current authorized staff actor, exact organization/client/grant and operation in the transaction. Mandatory reason and expected state plus append-event revision protect against stale or replayed changes. Self mutation is denied and hidden. Suspension, resume and revocation affect only the chosen course grant; payment evidence/holds are not changed.
- Added one compact, shared confirmation dialog with only available operations, exact learner/course, mandatory reason and dark backdrop. Localized action and feedback labels.

## Checks

- SQLite exact final suite: 1,067 passed, 25,057 assertions, 140 skipped (1,207 total).
- PostgreSQL: 17 passed, 959 assertions, zero missing foreign-key indexes. Real synthetic paid-training dispute remained blocking after administrative suspend/resume; only independent finance dismissal restored entry.
- PHPStan zero errors; Pint, TypeScript, SSR and client build passed; Vite+ 1,581 formatted/622 linted; 7,442 EN/FR keys, module refs 0, token check clean, staff navigation 9/9.
- Actual portal route denial (404) when suspended, restored (200) after resume, another course 200. Wrong client, stale/replayed state, empty reason, self controls, suspend-only operator and separate revoke/resume authorization tested. Audit history retained.

## Screenshots

Actual synthetic English 1440px desktop: mandatory reason, suspend selected course, resume selected course, other course unchanged. French dark 390px confirmation and cancel, no overflow or browser errors. Both screenshots visually reviewed. Self-visibility guard subsequently verified through real Inertia responses and full tests.

## Self-review against the guide

Shared modal and controls, attached inspector tab, concise consequence, no actions shown for unpermitted operations. Finance authority remains independent.

## Data

One additive permission migration. Synthetic data only, no live payment/email/deployment.

## Speed

20 register rows with a scoped count; optimistic revision projection from indexed grant history, one exact transactional transition. No per-row payment checks.

## Questions and gaps

Digital purchase entitlement view and independent restriction actions, client invitations and account security remain separate. No global account suspension implied.

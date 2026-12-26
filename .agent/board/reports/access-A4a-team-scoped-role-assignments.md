# A4a — Team-scoped role assignments

## Delivery

Explicit team scope is supported alongside organisation and unit scope. The role assignment service validates tenant, current membership, role delegation, dates, overlap and protected/self assignments; a team-only grant does not supply organisation-wide authority. Revocation preserves ended assignments. Access and Media use a shared membership-scope contract rather than treating a scoped grant as global. The existing role inspector shows actual team assignments and the legacy Settings role selector respects the same assignment authority.

## Verification

The initial test failed because an explicit team assignment was evaluated as global. The corrected real HTTP workflow, precise scope, delegated assignment restrictions, duplicate rejection, expiry and revocation passed. Final SQLite: 1,049 passed, 24,407 assertions, 140 skipped. PostgreSQL: 6 tests, 247 assertions; missing foreign-key indexes: 0. The additive migration ran on synthetic visual data. Real Chromium: English/light 1586px and French/dark 390px, actual team displayed in the role inspector; global role route denied for team-only reader, no browser errors. PHPStan/Pint/TypeScript/SSR/module isolation/token checks passed.

## Rollout and remaining work

The new team_id migration is additive. Once team-scoped assignments exist, an older release that ignores team_id must not be restored as-is: it could interpret a team-only grant as global. Retain the migration and use a compatible forward fix or safely retire team-scoped grants before any rollback. No production migration or deployment performed. Dedicated assignment register/dialog, audit history, account lifecycle and module-by-module resource permission migration remain separate.

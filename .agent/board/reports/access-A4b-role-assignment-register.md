# A4b — Role assignment register

## Delivery

Access has a dedicated assignment register with independent global viewing, creation and revocation capabilities. The tenant-scoped paginated search supports organisation, unit and team scope plus role filters; selecting a row shows real scope, dates and status. The role directory links to filtered assignments. Authorised administrators choose verified members, delegatable roles and relevant teams using bounded remote options; role codes are loaded in one batch and the existing backend validates every write. Ending assignments preserves their history. Remote picker logic is shared with the individual grant workbench.

## Verification

Red test confirmed the missing route. Targeted SQLite and PostgreSQL both 3 tests/171 assertions. Full SQLite 1051 passed, 24,492 assertions, 140 skipped. PHPStan 0, Pint, TypeScript, SSR build, module isolation and tokens. Six navigation tests. Actual Chromium on synthetic PostgreSQL: assign verified member to a team-scoped role, select and inspect, confirm ending, verify ended state; English light desktop, French dark mobile list/inspector visible. First fixture failed because member was not verified; fixed only synthetic fixture, then real flow passed twice. Screenshots reviewed; compact labelled modal and mobile list corrected. No deploy.

## Remaining

Role/assignment audit history, staff/client lifecycle and progressive resource permission migration.

# A3b2 — Review and edit canonical role permissions

## Delivery

The dedicated role directory now has real matrix editing for an authorized role administrator. Direct grants and inherited operations are distinguished using the server's registered grant relationships, including the draft preview. Only operations the administrator can delegate are editable. A compact review modal lists additions/removals and requires a reason; confirmation persists the changes, resets the matrix, and records the audit. Legacy grants are retained without accidental replacement.

Backend verifies global update authority under transaction, tenant-scoped role and permission records, exact registered operations, locked delegation witnesses for every changed operation, explicit authority for a wildcard, stale state revision, and no modification of own or protected top-level administrator roles. The legacy Settings permission writer now uses the same safeguards: exact permission IDs, canonical and legacy authority, stale revision and protected-role checks; its UI disables unauthorized changes. Neither path creates assignments. Existing approval and invitation read models remain intact.

## Verification

Red test confirmed missing capability; real targeted SQLite role editing/creation/directory 3 tests/143 assertions; targeted legacy/approval 3/221; exact PostgreSQL 4/247, indexes 0. Tests cover delegated denial, cross-tenant selected role, protected/self role, unknown legacy ID, stale revision, unauthorized root grant and active member suspension. Actual synthetic Chromium four EN/FR desktop/phone light/dark combinations, real manage grant and inherited view, review/save, protected role edit disabled in both new and legacy screen, read-only account no edit action, no page errors/overflow; screenshots privately reviewed. PHPStan 0, Pint/TypeScript/SSR/module isolation/token/whole VP passed. Final exact whole SQLite 1048 passed, 24,387 assertions, 140 skipped.

## Remaining

Role assignment create/revoke and explicit team scope, staff/client lifecycle and authorized role history remain separate slices. General module policy migration is not complete. No live production data or deployment.

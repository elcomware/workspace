# Access A7b — staff invitation creation

## Scope and decisions

- The staff accounts register links to one dedicated invitation wizard: identity, permitted organisation-wide role and expiry, then review. The former duplicated Settings form and list are retired. Contextual read-only routes do not expose create choices.
- Canonical `access.staff_invitations.create` is independent from view and revoke. Existing concrete invitation administrators are migrated without expanding wildcard grants. The organisation-wide role chooser reuses batched role authority.
- Both creation and verified acceptance recheck current delegation and protect the executive/owner roles. A revoked authority cannot issue or redeem an invitation. An already-active equivalent role is not duplicated; overlapping scheduled assignments are rejected. Suspended membership cannot be restored by invitation.
- Delivery uses the existing verified-identity invitation workflow. The new wizard never reveals the invitation token or sets a password. Existing authorised secure-link compatibility remains. No real mail was sent.

## Verification

- SQLite full regression: 1,059 passed, 24,785 assertions, 140 skipped (1,199 total).
- PostgreSQL focused invitation, role assignment and legacy workflows: 9 passed, 324 assertions; zero missing foreign-key indexes.
- PHPStan zero errors; Pint passed; TypeScript and SSR build passed. Vite+ check 1,572 formatted files, 621 linted with no warnings. 7,386 matching EN/FR catalogue keys, module boundary and token checks clean; eight staff navigation tests passed.
- Actual Chromium synthetic populated application at 1586×950: entered from Team accounts, completed identity, selected permitted Member role, reviewed seven-day expiry, submitted with local array mail, saw pending register. French dark phone (390px) read-only account: no wizard or role choices, API denied, no horizontal overflow. No browser errors. Reviewed screenshots of the wizard, register and mobile.
- Production, deployment and live provider credentials unchanged.

## Remaining

Scoped unit/team invitations, independent account security controls and separate client account/entitlement work remain. Do not interpret this organisation-wide invitation slice as completion of the whole access redesign.

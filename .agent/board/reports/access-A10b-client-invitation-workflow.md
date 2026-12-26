# Access A10b — Client invitation issue and cancellation

## Scope and outcome

Independent, explicit issuance and cancellation operations supplement the read-only client invitation register. Existing view-only manage alias remains view-only. The three-step workflow uses bounded, tenant/account-scoped shared-project and contact choices, requested approval permission, optional project-access expiry, and confirmation. Pending invitations may be cancelled with a recorded reason. No account password is chosen, and no project access exists before verified acceptance.

## Authority and compatibility

Invitation issuance records the original authority. Sending and acceptance revalidate that authority; existing invitations retain legacy semantics. Canonical invitations cannot be silently replaced or cancelled through the former portal management route. The original issuer must still hold both canonical view and issue privileges at acceptance. The legacy route displays cancellation only for legacy invitations. Scope and identity are verified independently of the UI. New permission rows are additive and granted only to legacy organization access managers; explicit resource grants remain separate. Rollback to pre-A10b application code is **not** supported while canonical pending invitations exist: the old code does not understand their provenance. Cancel pending canonical invitations or retain the A10b invitation authority logic before any rollback with live data. No schema rollback drops provenance.

## Verification

- SQLite full suite: 1,069 passing, 25,204 assertions, 140 skipped (1,209 total).
- PostgreSQL scoped invitation and permission tests: 5 passing, 234 assertions; zero missing foreign-key indexes.
- Tests cover legacy compatibility, independent permission, duplicate issuance, legacy reissue/cancel denial, queued delivery and recipient acceptance after issuer permission loss, restored permissions, verified recipient, and canonical cancellation.
- PHPStan zero errors; Pint, TypeScript, SSR and Vite production build, VP format/lint, 7,497 matching translation keys, module boundaries, token scan, and 11 navigation/resource-operation Node tests passed.
- Real Chromium English desktop 1440 and French dark mobile 390: actual searchable project/contact selection, three-step review, issue with approval permission, cancel with reason, updated row state, no horizontal overflow or page exceptions. Synthetic account/contact records and array mail transport only. No external mail, production data, deployment, or payment.
- Shared remote choice component retains the existing staff picker wrapper.

## Remaining

Account security and the broader staff/client route-family review follow separately; do not interpret invitation functionality as identity-wide account suspension. Hosted checks and preview synchronization must complete before release claim.

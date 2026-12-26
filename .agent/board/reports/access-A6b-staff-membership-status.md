# A6b — Staff membership suspension and reactivation

## Delivery

The selected team account now has distinct Suspend membership and Reactivate membership controls. Each requires a reason, shows the exact organisation-only consequence, and verifies the expected current status. The old membership-status write route no longer accepts broad legacy authorization or an arbitrary invited/active transition. The locked service rechecks the global staff-view and precise status operation inside a transaction, rejects self changes and protected organisation administrators, and requires verified email for reactivation. Existing roles, direct grants, history, unrelated organisation memberships and user/client accounts are retained. Two concrete operations are migrated only for previous membership administrators, with no automatic expansion of read-only roles. Resource manage remains a view convenience; suspend/reactivate are explicitly registered actions.

Membership history is independently audit-gated and loaded lazily from the same bounded record-history service. It projects the actual recorded transition, actor, date and reason, not arbitrary audit metadata. The new dialog uses shared modal/backdrop, chiseled textarea and compact actions.

## Verification

Test-first exposed the missing canonical definition. Final SQLite: 1,057 passed, 24,707 assertions, 140 skipped. PostgreSQL targeted status, staff and role history: 5 passed, 139 assertions; missing foreign-key indexes 0. The first PG attempt ran while the asset build replaced its manifest; the non-visual HTTP test now uses the same without-Vite setup as other route authorization tests, and the final PostgreSQL rerun passed. Separate actual browser verification used built assets. Tests cover protected/self/foreign denial, required reason, stale status, independently denied restoration, invited and unverified-account denial, unchanged other tenant membership/role, and idempotent migration mapping. PHPStan 0, Pint, TypeScript/SSR, module isolation and tokens passed; shared catalogues have 7,348 keys each.

The populated synthetic database was upgraded. Actual Chromium owner suspended a synthetic staff reader, verified the existing authenticated session was denied access, reactivated the membership, and saw both reasons in the audit tab. The read-only reader had no lifecycle or audit controls, and account access returned on reactivation. French/dark 390px layout remained usable with zero page errors. Desktop screenshots inspected; the reason field's focus, padding and modal spacing were refined and the full flow rerun.

## Remaining work

Separate staff invitations, external/client account administration and account-wide security controls remain to be built or migrated. No production user, data or deployment was changed.

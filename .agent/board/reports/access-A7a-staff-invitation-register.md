# A7a — Staff invitations register and revocation

## Delivery

Staff invitations now have an independent Access entry and a paginated register with real pending, accepted, expired and revoked totals, search, status filters and selected-record details. It does not project invitation tokens or hashes. Staff invitation viewing and revocation are distinct canonical operations; prior invitation administrators receive only concrete capabilities, without expanding role-only administrators or scope. The existing creation workflow remains available until its new authorized workbench is implemented.

A pending invitation may be revoked with a required reason and a locked, independently rechecked permission. Revocation preserves its originally scheduled expiry, records the actual revocation, and backdates effective expiry so even an earlier release which does not read the new marker will refuse the link. Matched verified recipients see an unavailable/revoked claim, while a wrong account still receives the same indistinguishable invalid response. The queued notification also refuses revoked links. Existing memberships and recipient accounts are not changed.

## Verification

Initial HTTP test found the missing permission then the missing Inertia page. Final SQLite whole suite: 1,058 passing, 24,775 assertions, 140 skipped. PostgreSQL targeted staff invitation register/email/presentation: 6 passing, 369 assertions; missing foreign-key indexes 0. Test verifies tenant and permission denial, mandatory reason, replay of revoke, original expiry/effective invalidation, queued notification denial and verified-recipient versus wrong-recipient privacy. PHPStan 0, Pint, TypeScript and SSR passed; module isolation 0 refs, tokens and translation catalogues passed (7,372 per language), navigation 8/8. A populated synthetic database upgraded successfully. Real Chromium owner opened and revoked a pending invitation, the read-only French/dark 390px viewer had no action, and the matched recipient could no longer accept. Screenshots of the register, confirmation dialog and revoked claim were inspected. No horizontal overflow or page errors. No real email was sent.

## Remaining work

Add dedicated staff invitation creation and multi-scope assignments, strict current delegation at creation/redemption, then client invitation and entitlement administration. The existing creation path is unchanged except that it preserves explicit revocations. Additive schema only, no production changes.

# A4c · Shared document designs and canonical permissions

## What I did

Shared letterhead and template creation and revision now require separate resource permissions. Template revision allocation determines whether the name is new or existing under its organisation lock, and the exact operation is checked before writing. Existing brand profile references require brand-read authority. A letterhead creator cannot silently take another profile's default assignment: moving an existing assignment requires brand-update permission and the transaction rolls back when missing.

The Studio independently projects brand creation/revision and template creation/revision actions. Create-only staff may make a copy but not overwrite the source. Update-only staff may revise a current template but cannot rename it into a newly created template. Shared-design editing no longer depends on a document-wide boolean.

Removed the superseded document-wide grant from active code, bootstrap and role definitions. Historical migration inputs remain only for removing the old records. All 20 current Documents permission codes describe registered resource actions or same-resource convenience grants. No business record is deleted.

## Checks

- Full SQLite suite: 1,080 passed, 25,725 assertions, 140 skipped. Targeted Documents: 12 passed, 473 assertions. PHPStan 0 and Pint passed.
- PostgreSQL Documents and Sales write tests: 13 passed, 515 assertions; zero missing foreign-key indexes.
- Fresh isolated PostgreSQL migration and seed completed; existing Integrations/Reporting no-seeder warnings. Zero obsolete Document grants and 20 distinct current Documents codes.
- Existing isolated SQLite demo upgrade: one obsolete grant before, zero after; 20 current codes and the same five existing documents after migration.
- Types, client/SSR builds, VP check (1,602 files formatted, 626 lint clean), 7,602 matching translations, zero cross-module violations.
- Four actual Chromium users: brand-create-only English desktop created a new copy; brand-update-only English dark desktop revised the existing letterhead without a copy control; template-create-only English desktop saved a new shared template without edit authority; template-update-only French dark phone revised an existing template with the name read-only. No page errors. Database confirms original profile retained its Report default, copy has no conflicting assignment, and the revised template has both original revision 1 and actual browser revision 2.
- Negative tests verify create-only cannot update a profile, cannot seize a default, and cannot revise an existing template. The default conflict rolls back without leaving a new profile.

## Self-review

All active Document Studio and Sales document-draft operations use the canonical resource permission model. The remaining broad permissions in unrelated modules are not hidden or renamed. Source-directory scope is preserved as Delivery and People migrate. No live accounts, emails, payments, deployment or production data touched.

## Data

Migration 000069 registers the remaining shared-design operations, maps reviewed old role authority and deletes obsolete permission references only. Existing documents and document versions retain their historical stationery snapshots.

## Speed

Template revision allocation is serialized on the organisation row; letterhead conflict checking locks the bounded saved brand set and obtains the extra operation witness once. No new external dependency or schema changes.

## Questions and gaps

Continue the canonical conversion in Communications and the other remaining domains.

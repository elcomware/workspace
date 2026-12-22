# M1 · Immutable internal document reference

## What I did

- Add nullable `documents.internal_reference` (40 characters) with organisation-scoped unique constraint, explicitly leaving historical rows unchanged.
- Allocate the document reference using the organisation’s configured `document` numbering scheme inside `CreateDocument`'s existing transaction, based on the record creation date. All production document draft paths use this action. The field is not mass assignable; revision updates retain the original reference. Audit records include the assigned value.
- Register the source column so existing issued values prevent reuse; disable automatic historical backfill.
- Surface the separate reference in the Document Studio library below the subject, with an optional column for search/sort/export. Do not populate or overwrite `document_versions.content.reference`, the dated/printed correspondence identifier, or any exported historical document. The user can still edit the printed reference where appropriate.

## Checks

- Red: two new tests failed because internal references were null.
- SQLite targeted Documents, numbering and translation checks: 29 tests / 427 assertions; later strengthened the historical content assertion to be independent of JSON key order.
- PostgreSQL targeted: 20 tests / 205 assertions. Initial run identified a JSONB key order test assertion, not a content mutation; compare exact historical field values and count rather than map insertion order.
- Actual isolated PostgreSQL concurrent document creation: 8 workers, 40 transactions, 40 distinct `DOC-2026-0001`–`DOC-2026-0040` references, rollback and reuse `DOC-2026-0041`, 41 actual document records and 41 versions, second tenant starts independently. The durable concurrency harness is `python3 -P scripts/agent/document-numbering-concurrency.py PATH_TO_WORKSPACE` (safe Python path prevents the unrelated repository `tokenize.py` from shadowing the standard library).
- PHPStan, Pint, frontend checks and production web/SSR build passed locally. Exact hosted CI and independent review required.

## Screenshots

Actual authenticated synthetic workspace at 1440/1180/390 × light/dark × EN/FR. Private 12-image gallery reviewed: first run found the additional default reference column squeezed the subject/date on narrower desktop; corrected to compact secondary reference with optional hidden column. Final browser rerun confirms readable reference and localized accessible label at all widths plus no horizontal viewport overflow. Actual search by internal reference found the correct record and excluded the old one; the optional column was enabled and disabled successfully.

## Self-review against the guide

The internal reference is free of user-entered overrides. No extra dashboard queries; compact label uses existing tokens and shared DataTable. Legacy records show no invented reference. Configured printed reference, title, dates and other authored fields remain unchanged. A separate user-controlled optional column and search can expose the reference where needed.

## Data

One additive migration verified on disposable loopback PostgreSQL `elcomware_freshcheck`. Existing historical nulls are intentionally not backfilled. Demo seeder unchanged, no production or owner development data touched, no invoice/payment path changes.

## Speed

One tenant/reference unique index and existing transactional counter allocation. Existing creation, version and library queries reused; no per-record query added to library. Actual concurrent allocation verified on PostgreSQL, not a production load benchmark.

## Questions and gaps

Legacy internal backfill and other non-adopted numbering types (supplier semantics and separate business workflows) remain distinct plan items. No claim that all T02 types or staging gates are complete.

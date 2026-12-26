# A4b · Document entry operations

## What I did

Document creation, revision, submission for review, final status, archive/reopen and export now have distinct resource permissions. A positive current document-read grant is required for every entry mutation, and the server holds the operation's permission witness for the transaction. Revisions retain tenant and owner scope; organisation-wide operations require explicit all-document read authority. Archive batches lock the selected rows, reject missing or unauthorized rows before changing any, and retain audit history.

Sales outreach and proposal drafts require both current Sales authority and actual document creation authority. The editor shows only the relevant create/save/review/copy and archive controls; a reader can preview a saved version independently of the explicit export affordance. Export permits only the visible document data already returned to the authorized viewer. This is a client-side export control, not a promise that a user who can view content cannot manually copy it. Draft recovery requires the exact current create or update capability.

## Checks

- Whole SQLite suite before final test expansion: 1,079 passed, 25,667 assertions, 140 skipped.
- Final targeted SQLite Documents: 11 passed, 441 assertions. PostgreSQL Documents and Sales write tests: 12 passed, 483 assertions. Missing foreign-key indexes: 0.
- PHPStan zero errors, Pint passed, TypeScript and Vite/SSR built, VP check passed before the last browser-driven navigation correction; final build passed. 7,602 consistent translation keys.
- Independent allowed/denied create, revision, review, finalization and archive checks. A mixed authorized/unauthorized archive batch leaves the authorized record unchanged.
- Real Chromium: create-only English desktop saved a new record then returned to the library; update-only English desktop saved version 2 with no create/copy/mark-ready controls; export-only French dark phone downloaded a genuine Word document from its permitted record preview; archive-only English dark desktop archived its own row without showing compose. The Word ZIP integrity check passed and the actual synthetic document body was present. No browser page errors.
- Browser review found an incorrect return state for create-only users after saving. Fixed it and completed the entire four-persona sequence again.

## Self-review

The existing shared brand/template editing permission is intentionally not removed in this slice; convert those actual operations next. A document create grant does not confer a Sales, Delivery or People source-directory read. Broader Delivery and People source permissions are replaced when those families migrate, preserving scoped source boundaries. No live data or deployment.

## Data

Migration 000068 registers the entry operations and maps old broad role grants to concrete operations. Fresh test bootstrap and existing scratch SQLite upgrade both worked; no business data removed.

## Speed

No new schema or external service. Existing visible history bounds retained. Mutating operations use transactional permission witnesses and document locks; archive validation is a single tenant-filtered batch.

## Questions and gaps

Complete the separate brand and template operation permissions, remove superseded document-wide authority and its remaining calls/seed records, and recheck all source consumers.

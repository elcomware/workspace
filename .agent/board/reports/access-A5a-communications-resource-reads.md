# A5a · Shared inbox and mail queue views

## What I did

Separated shared conversation visibility from mail-queue visibility. Mere membership no longer reveals either. The Inbox route defaults to a permitted view and denies an explicitly unauthorized view; navigation and the header unread badge use the same server-resolved resource capabilities. A mail-queue operator can see the mail queue without opening conversations or seeing their unread count. Own notification records and their self-read endpoint remain private to the recipient.

Removed unused duplicate full mail, member and document-version lists from the page payload. Only the active permitted table is loaded, and the mail summary uses grouped counts. Shared conversations are not loaded for a mail-only user. Read-only UI shows permitted attached tabs and actual content, without dead reply, preview-as-client, new-message or export controls. CRM links need the relevant Sales permission.

## Checks

- New failing test reproduced unauthorized shared-inbox HTTP 200 before implementation. Final real denied requests return 403, with no navigation or unseen conversation count.
- Full SQLite suite: 1,081 passed, 25,770 assertions, 140 skipped. Final targeted SQLite and PostgreSQL: 23 passed, 379 assertions each; zero missing PostgreSQL foreign-key indexes.
- Initial full test exposed a numbering-screen query-budget regression from rereading authority in the badge service. Reused the server-resolved request permission snapshot with its matching active membership instead. The full suite and original under-30-query gate both passed. No query-budget threshold changed.
- PHPStan zero errors, TypeScript and client/SSR builds passed, VP check 1,603 files formatted/626 lint clean, 13 navigation tests.
- Real Chromium: English 1440 conversation-only reader saw one unread synthetic conversation, no mail or reply controls; French dark 390 queue-only reader saw one actual queued item, no conversations, unread badge zero; unrelated account creator HTTP 403 and no Inbox navigation. Cross-view requests from each permitted persona also returned 403.

## Self-review

This slice covers data and navigation reads; actual communication mutations will be converted in the next slice, without sending external messages. Mail queue metadata is a distinct authorized register, not document contents. Document revision selection for a future queue action must enforce its own document access.

## Data

Migration 000070 registers the distinct read operations and maps established communications operator roles. Scratch isolated SQLite upgrade completed; no owner data or live email touched.

## Speed

Reused existing request authority projection for the unread count, removed unneeded broad payload queries and restricted server table loading to the selected authorized view.

## Questions and gaps

Convert reply, shared read state, simulated inbound preview, mail queue creation/dispatch status, notifications and export affordances. Verify document source scope and remove the superseded communications-wide grant once all actual consumers are converted.

# G3 reviewed printable letterhead implementation plan

Goal: produce one genuinely reviewed, private, printable A4 HTML letterhead through the existing paid-generation lifecycle, without expanding production availability.

Approved approach: a second bounded deterministic template, separate default-empty approval config and exact accepted key/version, versus duplicating a storage/lifecycle or adding unsupported server PDF software. Existing safe HTML output is sufficient for browser print to PDF. Keep the existing signature renderer, schema, fingerprint and HMAC bytes unchanged. No arbitrary markup, logo upload, network, payment activation or real customer data.

- [x] Pure test-first LetterheadFields and LetterheadRenderer: required organization, optional tagline/address/contact fields; strict length and URL/email/tel limits, no unknown fields/control characters; escaped UTF-8, A4 printable document, compact header with tagline directly below, footer positioned at bottom; golden reference bytes.
- [x] Internal template dispatcher: exact key/version/config/review/fingerprint, common fields interface; no new storage schema and legacy signature record version remains immutable. Reuse scope, payload and renderer authority across supported templates; ensure signature fingerprint and digest regression unchanged.
- [x] Exact canonical synthetic order: reviewed template, current accepted line and verified intent, encrypted bounded input, cross-template refusal, approved one-use reservation, worker result and current buyer read; stale/held/expired/unknown capability denied, input/output purges unchanged.
- [x] Capture actual A4 print proof from synthetic HTML using shared browser; print-to-PDF local evidence only, not server PDF feature. Exact SQLite/PostgreSQL, scoped PHPStan, formatting and module boundaries checked. Preserve G2 prerequisite, no main/force/deploy/workflow/lock writes.

- [ ] Publish task-only PR and pass exact hosted gate once G2/capture base merges.

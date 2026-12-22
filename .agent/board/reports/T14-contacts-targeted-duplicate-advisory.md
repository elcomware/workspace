## What I did

Opening Add contact or Import prospects no longer fetches historical addresses or briefs. The read-only advisory runs for the entered contact and brief at submission time, or for up to 100 valid entries at import preview. It returns only zero-based matches among the submitted candidates. Editing an existing enquiry or explicitly starting a new brief for an existing contact still bypasses this duplicate advisory.

## Checks

- Test-first 405 demonstrated no targeted endpoint on the previous source. Endpoint and directory checks cover sales-manager permissions, tenant separation, casing and Unicode trim/folding, email/phone forms, exact same-brief versus another brief, candidate ceiling and missing historic partial prop.
- Independent privacy regression reproduced 302 for invalid HTML-form requests before correction. The advisory now forces JSON, returns 422, and neither echoes nor flashes the entered contact or brief.
- Scoped formatter, PHPStan, frontend formatting, TypeScript, client and SSR built cleanly.
- Synthetic Chromium English desktop/French mobile covered immediate dialog opening without requests, the known single duplicate, stale import preview after changing input, local and stored duplicate flags, and no enquiry or import writes.

## Screenshots

Browser evidence shows the final single/import checks and compact bilingual workflow.

## Self-review against the guide

The advisory uses the historical directory projection semantics without returning its rows. The database shortlists candidate contact keys and the server performs final canonical comparison. If the internal candidate ceiling leaves a result unresolved, the request reports unavailable; the UI does not treat it as duplicate-free. Final import validation/atomicity and CaptureEnquiry were not changed.

## Data

No historical addresses, briefs or unrelated record identifiers are returned. Authorization is checked server-side before validation/query, and the response is private and non-cacheable. No actual customer data used.

## Speed

Measured on fresh PostgreSQL synthetic histories of 100, 2,000, and 10,000 entries. Old historical JSON was 21,493 / 432,894 / 2,168,895 bytes (3.32 / 7.99 / 46.91ms). Targeted two-candidate JSON was 15 bytes in all three cases (4.04 / 4.78 / 16.75ms). These are isolated observations, not latency guarantees.

## Questions and gaps

Computed address normalization still scans tenant candidates within the database; no claim of indexed constant-time lookup. The endpoint caps transferred/internal candidate rows and can report unavailable for dense matches. The existing main pipeline records and final import are out of scope.

# C4 · Private same-byte release preparation

## What I did

Added the internal, default-deny buyer delivery authority and private prepared attachment contract. The Media adapter accepts only a current exact buyer/grant witness with an approved immutable release version. It uses the existing release eligibility checks and the single bounded hash reader for both existing queued byte verification and delivery preparation. The approved content is copied into a private temporary file in 64 KiB chunks; bytes and SHA-256 are checked before a resource is returned. The same verified bytes are served once from the resource, not reopened from mutable storage. The release and current grant witness are resolved again after preparation. Temporary handles close on denial, failure or completion. Neither witness nor resource may be serialized.

A separate configuration value `WORKSPACE_COMMERCE_DOWNLOAD_MAX_BYTES` defaults to 32 MiB with a strict 512 MiB hard ceiling. The same limit applies to rights evidence verification. Reviewed software may use explicitly recognized installer formats as attachment-only octet stream; template downloads cannot use executable types. Generic binary packages require an approved software fulfilment and recognized installer extension. No original object path, arbitrary Media identifier, external URL, route or public attachment endpoint is added.

## Checks

- Focused complete Media release suite: SQLite 10 tests / 91 assertions; PostgreSQL 17.12 10 / 91. The first PG run exposed an existing expected foreign-key exception aborting its outer transaction; the same assertion now uses a savepoint, preserving the failure expectation.
- PHPStan changed contracts and Media services: zero errors.
- Whole Pint passed; module reference gate 0; generated catalogues consistent (6,186 keys each after current main reconciliation); whole npm check passed (1,317 formatted files, 555 linted).
- Whole Pest, full PHPStan and TypeScript were not rerun locally on the combined base; exact hosted verification is required. No UI, CSS or frontend behavior changed.

## Screenshots

Not applicable. This is an internal file preparation boundary without routes or visual controls. Synthetic tests prove same bytes and the exact private disposition.

## Self-review against the guide

No inter-module class imports. The nullable core authorization contract remains unbound to the live grant authority and fails closed. No cached proof or new public file path. Existing commercial release eligibility and queued verification remain in the same Media domain. Tests cover missing/corrupt same-size content, corrupt evidence, size ceilings, foreign/wrong buyer/version, grant loss and release withdrawal after preparation, one-use resource, non-serializable payload, and software-only installer disposition.

## Data

No migrations, storage setup changes, real files, provider actions, user accounts, customer distribution or activation. All fixtures are disposable and synthetic. The only configuration is a bounded per-attachment limit.

## Speed

Streaming verification uses fixed 64 KiB chunks, never loads the whole release into memory and never opens it twice. Metadata lists have no new I/O. Disk usage is explicitly bounded per preparation; the later HTTP lane must add appropriate aggregate concurrency and rate limits before activation. No locks remain held over byte I/O in this adapter.

## Questions and gaps

No actual buyer download is enabled. Portal must bind the real current grant witness only after verified settlement and restrictions are available, then apply immediate final authorization/reservation at the eventual HTTP boundary, attachment/no-store headers, rate/concurrency limits and audit. An adapter result is not a reusable bearer token. In-progress download bytes cannot be clawed back after release. Production temporary storage capacity and approved size must be reviewed before enabling. No real digital settlement is claimed.

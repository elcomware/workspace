# T14 · Private ingest and public-copy write integrity

Fixed two additional write-failure paths because the configured Laravel disks can report false without throwing. Private library ingest checks the write before creating asset/version state; failed writes compensate only fresh ULID keys, never an older version. Publishing verifies private source bytes are readable, refuses replacing existing immutable public keys if actual content differs, creates new version paths before removing superseded copies, and wraps new copy metadata in a DB transaction. If new-path write fails, only newly attempted paths are cleaned; prior public files and rows remain. Failed withdrawal retains tracking metadata and reports failure rather than forgetting still-public bytes. Existing exact-content public paths may be reused; repair for conflicting bytes must be explicit rather than partial overwrite.

## Evidence

Agent isolated SQLite Media feature suite: 34 passed, one existing skip, 477 assertions; scoped Pint and PHP syntax passed. Actual temporary Flysystem LocalFilesystemAdapter exercised `throw=false` and `throw=true` including partial writes. Failure on later public rendition after new original write leaves old direct files and metadata intact; retry swaps successful new files. Same-version changed private bytes with adapter armed to fail performs no overwrite attempt and retains existing public bytes/row. Failed delete retains the inventory row. No owner database, real customer media, migrations, workflow, dependency or permissions changes.

## Boundaries

Existing dynamic slot resolution continues to select the current private version; no fallback-policy or scanner semantics change. Cross-store crash atomicity, overlapping concurrent publishes, actual remote adapter errors and repair policy need staging rehearsal. This is a concrete local false-write/data integrity fix, not a claim of external scanner or production storage readiness.

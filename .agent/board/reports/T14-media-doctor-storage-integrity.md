# T14 · Media Doctor storage repair integrity

A failed private read, write, delete or move must not be presented as a successful repair. The Doctor now checks the actual bytes and checksums of recovered repairs, preserves original placement when a move fails, and retains an issue unless the durable required files are present. It does not change publication permissions or scanner status.

## Evidence

The isolated Media feature suite with the parallel ingest/publication and rollback corrections reached 44 passed, 1 existing skip, 631 assertions. Scoped Pint passed. The Doctor-specific fault injection exercises null and thrown reads, partial false/throw writes, false deletes and moves, and invalid image content with a temporary local Flysystem adapter. Failed repair remains visible and the original pointer is not repointed to a missing file.

## Bounds

Local synthetic data only. No live remote adapter, user database, external media, workflow or dependency changes. This correction is separate from publication rollback and host backup/restore rehearsal.

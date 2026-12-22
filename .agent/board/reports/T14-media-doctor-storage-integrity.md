# T14 · Media Doctor storage repair integrity

A failed private read, write, delete or move must not be presented as a successful repair. The Doctor now checks the actual bytes and checksums of recovered repairs, preserves original placement when a move fails, and retains an issue unless the durable required files are present. It does not change publication permissions or scanner status.

## Evidence

The isolated Media feature suite with the parallel ingest/publication and rollback corrections reached 44 passed, 1 existing skip, 631 assertions. Scoped Pint passed. The Doctor-specific fault injection exercises null and thrown reads, partial false/throw writes, false deletes and moves, and invalid image content with a temporary local Flysystem adapter. Failed repair remains visible and the original pointer is not repointed to a missing file.

## Bounds

Local synthetic data only. No live remote adapter, user database, external media, workflow or dependency changes. This correction is separate from publication rollback and host backup/restore rehearsal.

## Independent review correction

Legacy public-link audit now checks existing destination size and SHA against the recorded authoritative asset. It never treats an existing partial file as healthy and does not overwrite an extant mismatch. Repair verifies the private source against authoritative metadata before writing, then verifies the written data. Fault regressions cover equal-size corrupt private bytes, partial write plus failed cleanup, a second read-only and fix scan, and explicit cleanup followed by verified retry. Combined isolated Media suite 44 passed, one existing skip, 647 assertions; scoped Pint and PHP syntax passed. An independent current public-copy republish path has a separate authoritative-source check follow-up.
\nHosted CI PHPStan found repeated exists checks after mutation. File-specific re-probes now retain the postcondition check without analyzer assumptions; scoped PHPStan and Pint pass, isolated Media 46 passed/661 assertions/1 skip. No analyzer suppression or workflow change.\n

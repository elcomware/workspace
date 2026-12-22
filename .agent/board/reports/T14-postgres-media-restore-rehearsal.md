# T14 · Isolated database and media recovery rehearsal

## Verified

On 22 December 2026 UTC, two isolated application copies and a disposable PostgreSQL 17 cluster with separate source and restored databases were used. Only the source database was migrated and seeded. Source was quiescent: no workers, scheduler or HTTP process at capture. An independently generated SHA-256 manifest included 653 private/public stored files. The custom database dump was 1.2 MiB and the media archive 39 MiB; archive hashes were checked before restoration. A single-transaction pg_restore into the empty database and separate media extraction took 2 seconds in this small local fixture, not a production recovery-time objective.

Restored counts exactly matched the source: 4 users, 1 organization, 3 memberships, 138 media items, 430 asset records, 223 public copies, 616 validated foreign keys, 0 queued jobs and 0 failed jobs. Every file hash matched independently before any restored-app writes. Both Media Doctor runs were healthy and both foreign-key index audits reported zero missing foreign-key indexes.

The restored application alone then ran on an isolated loopback server. An anonymous public media URL returned exact restored bytes; the unauthenticated private download was denied. Real login with the seeded account succeeded and the private download SHA-256 matched its authoritative asset metadata. An authenticated new upload persisted as one record in the restored database and zero in the source. External mail was disabled, no queue replay was performed and no user database or customer media was used.

## Remaining deployment gates

The HTTP rehearsal used a fresh synthetic app key, not recovery of the original application encryption key. Secret recovery, encrypted database parameters, real object-store credentials and persistence, PostgreSQL target version, backup encryption/retention/PITR, representative data volume, measured host RPO/RTO, role/tenant isolation under restored mixed data, and supervisor/SMTP/Redis/host configuration must be tested on isolated staging before releasing. Restored mail, integration and payment jobs must not be blindly replayed; reconcile side effects and pending outbox items before authorizing individual retries. The two-second result must not be used to promise production restore duration.

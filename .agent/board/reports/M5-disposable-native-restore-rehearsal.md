# Native-style backup/restore lab – exact archive 06b98112

Executed 23 Dec 2026, final run exit 0. Verified exact commit `06b98112b6f3fafab6294c2c0d188230ada3124e`, archive SHA256 `74759cdbc8e2aeeb6df41fbebebb1c87ac063073c715bbedb6b88cb5b41a02b3`. No worktree or remote mutations, only disposable local cluster and extracted archive. No real credentials or owner data; no public provider calls, host changes, root privileges, deployment or production claims.

## Actual observations

- PG TLS verify-full `workspace_staging:stage_migrator:true` and `workspace_staging:stage_app:true`; authenticated Redis TLS PONG; raw/effective check-runtime before migrations, after restricted-role config/route cache, and restored runtime. Migrate --force only on new isolated database, no seeders or migrate:fresh.
- Fixture: synthetic owner and client, third outsider owning a separate tenant; real portal access and project deliverable asset produced through LibraryIngest, CreateDeliverable, PublishDeliverableVersion, GrantPortalAccess; real PublicCopies::publish; two explicitly synthetic ledger accounts and a single balanced journal posted via PostJournalEntry. No official rates seeded.
- Actual PHP-FPM and nginx syntax/HTTPS checks before and after. /up, /en/, /fr/, /login, /portal, /build/manifest.json 200; /register 404; /.env 403; nonexistent PHP 404; wrong Host 421. Owner/client/outsider login each 302, fresh cookie jars each phase.
- Actual before/after: selected client project 200 and shared private asset 200; outsider project+asset 403/403 and finance CSV 404; client finance CSV 404; owner CSV 200; published media 200; private path via public storage 404. CSV exact content:

```
Date,Journal,Reference,Description,Debit,Credit,Balance
2026-01-15,OD,OD-2026-00001,"Synthetic restore opening",123.4500,0.0000,123.4500
```

- Quiesced source app HTTP stopped, no worker launched. Custom pg_dump and private/public files tar included. Encrypted local backup, separate APP_KEY and backup pass files (mode 0700 containing directory, umask077); db.dump and storage.tar checksum verification both OK. Backup duration 374ms. Source DB renamed inside isolated PG to preserve it; fresh same-name workspace_staging DB created, pg_restore --exit-on-error as migrator; new storage directory, original source storage separate. APP_KEY read separately; config/route caches rebuilt; Redis prefix changed, no Redis backup/replay. Actual restricted app identity and TLS rechecked. Laravel decrypt synthetic key marker; every Asset original private object SHA256 + size matched metadata; one posted journal, two lines.
- Binary cmp before/after private bytes, public bytes and CSV all passed. Hashes: private ef1626d09b474f9faefeda0b4b19c3a69a204f3d546bc3a7cc2121e7f68d7b8d; public 35f9c8b3b2c3cc121c87af30f7fc7122c78fa2c9ff4129429ae46cdc6b13fbc8; CSV 859ca7291bc6aa34d69e5f02bd60e0803d11caf563c24ebf7d769bfe8ad20f3d.
- Zero synthetic SMTP receipts, prohibited all external mail (sink only); no worker launched or blind replay; activation fences off. 7123ms restore start to successful all-HTTP verification. Quiesced RPO zero observed fixture writes, _not measured production service RPO_; No representative data volume.
- Final line: `REHEARSAL stage=done exit=0; temporary processes stopped.` Separate check: run directory absent, unique ports 55473/56393/18444/19085/2528 all bindable again.
- Two earlier attempts reached fixture/HTTPS but stopped on test-harness expectations. First logged no per-request detail; second showed expected 404 but actual 403 for outsider (correct authorization denial). Harness now accepts 403/404, actual values explicitly recorded above. No app code changes required.

## Limitations / production gate still open

This verifies restorability of a tiny, quiesced synthetic source in the same disposable PostgreSQL lab. Encryption uses OpenSSL AES-256-CBC + PBKDF2 with internal checksum manifest solely as a diagnostic, which is not authenticated against a malicious backup modifier. Production requires authenticated backup encryption, separate secure key custody, immutable/offsite/versioned encrypted backups, integrity verification, full permissions and actual host/network, production-sized retention and RPO/RTO objectives, independent fresh cluster and versioned object-store restore if used, actual host secrets/SMTP provider/HTTPS origins and worker/queue policy approved and tested. Actual native Unix socket/systemd, container stage and operator restore/restart/rollback on target host not attempted. Port 18444 and TCP FPM 19085 diagnostic only. Redis queue namespace deliberately distinct; no claim pending job recovery or replay safety at scale. Session data restored from DB, but only fresh logins verified; actual production runbook must decide whether prior sessions should be invalidated. Lab key canary confirms continuity, not key escrow security. No production-ready certificate.

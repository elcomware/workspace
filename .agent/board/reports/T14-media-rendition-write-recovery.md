# T14 · Media rendition write failure and worker recovery

## What I did

The existing queued job assumed storage writes succeeded even when the configured disk returned false. It could create an asset and ready rendition for missing bytes. Convert a false result to the same Flysystem write exception as a throwing disk **before** updating any rendition/asset state. Already completed presets are retained and skipped on retry. Added three attempts, 10/30 second backoff and 60 second job timeout (must be lower than the actual worker reservation, 90 seconds by default). Existing HTTP jobs dispatch after their top-level database transaction; intentional synchronous seed, doctor and ingest commands remain unchanged.

## Checks and live rehearsal

Red regression with an actual temporary Flysystem LocalFilesystemAdapter configured `throw=false`: no expected error before fix. Throwing adapter already raised. Green Media suite: 27 passed, 1 skipped, 394 assertions, both adapter modes, PHP lint and scoped Pint pass. Synthetic 1280×800 PNG and actual four WebP renditions, widths and SHA-256 checks; completed 160px rendition IDs preserved.

Root repeated through actual Laravel **database queue worker** against an isolated PostgreSQL schema and real local storage. The app uploaded a new synthetic image and queued one job; deliberately blocked the 320px destination with an empty directory inside that scratch storage only. First queue worker printed FAIL; item remained processing, only thumb_160 ready, one queued retry, attempts=1. Removed the deliberate empty directory, waited 11 seconds for the configured backoff, ran worker again: DONE, item ready, thumb_160/thumb_320/thumb_640/web_1024 ready, jobs=0, failed=0. Verified file bytes match each stored SHA-256. `php artisan media:doctor` printed `Media storage is healthy.`, missing files/renditions/orphans/public leaks all 0.

## Data and limitations

No database migrations, owner database, public assets, external services, workflow or lockfile changes. Only fictional scratch image. Remote object-storage transport and a permanently exhausted retry need production/staging rehearsal and operational recovery policy; this slice fixes the false-return path rather than redefining the item's business state or deleting deterministic keys during a concurrent retry.

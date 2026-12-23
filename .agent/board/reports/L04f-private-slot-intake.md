## What I did

Added an explicit, read-only preview and version-pinned private staging command for the complete 49-slot candidate inventory. It verifies the exact source type, size, hash and current editor, never publishes or assigns a slot, and never overwrites existing records. The earlier eight assets are staged first; the exact previously reviewed poster can be reused. Documented the separate owner-review and editor publication step.

## Checks

| Check                                  | Command / observation                                                    | Real observed result                                                                                       |
| -------------------------------------- | ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------- |
| Focused tests                          | Pest, isolated SQLite                                                    | 5 passed; 127 assertions                                                                                   |
| Focused PostgreSQL 17                  | Same tests, fresh isolated database                                      | 5 passed; 127 assertions                                                                                   |
| Static analysis                        | PHPStan changed action/command                                           | 0 errors                                                                                                   |
| Formatting & module boundary           | Pint, vp check, xmod                                                     | passed; 0 refs                                                                                             |
| FK index audit                         | php artisan db:index-audit                                               | Missing foreign-key indexes: 0                                                                             |
| Actual private intake                  | Synthetic PG17 and local storage, synchronous renditions                 | 56 original files verified; 48 new slots + one reused; repeat 48 unchanged; 0 public copies or assignments |
| Synthetic publish/assignment rehearsal | Existing normal public-copy and slot controls on disposable fixture only | 49 exact resolved originals; 87 public copies; media doctor: Media storage is healthy.                     |
| Populated public delivery              | Ordinary local HTTP GET of all 49 stable slot routes                     | 49 HTTP 200; exact byte sizes and SHA256; includes downloadable originals and previews                     |
| Bilingual populated SSR                | Actual PHP and Node on loopback                                          | EN/FR correct reviewed hero, three service links each; ten resolved media URLs each returned bytes         |
| Exact source CI                        | GitHub Actions 51417620432                                               | success                                                                                                    |

The extracted PHP development server initially returned a 404 for media delivery while an ordinary in-process application request returned 200. The local testing PHP ini excluded environment variables from the server request; setting the test server's variables_order to EGPCS restored its intended disposable storage configuration and the normal HTTP checks passed. No source or deployment workaround. Actual staging must confirm canonical mounted storage.

## Screenshots

No UI layout changes. The populated homepage HTML and media delivery were verified as above. Hydrated browser screenshots remain unverified due the local Chromium socket restriction.

## Self-review against the guide

Uses the existing site/slot structure and private media actions, no new visual controls, no assumed ownership, rights or demo records. No public change caused by the intake command.

## Data

Disposable test PostgreSQL/SQLite only. The synthetic publish and assignment step was separate from private intake, not an approved release. No real original, user, client or financial record was written to any production system. No migrations or lockfiles changed.

## Speed

A bounded one-time operator intake; no runtime query or cache additions. No throughput or latency claim.

## Questions and gaps

Owner must approve exact actual public copy, resource contents, asset rights/placements and catalogue entries before production switch. Actual ARM/PG18 private populated staging, hydrated browser, host backups and deployment remain unverified.

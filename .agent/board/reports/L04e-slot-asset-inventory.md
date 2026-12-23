## What I did

Matched the fixed public media slot catalogue to versioned brand and website asset candidates, one file per slot, with exact hashes, sizes and review status. Added a read-only verification step before packaging the release. No automatic import or publication.

## Checks

| Check                  | Command                                                       | Observed result                                                      |
| ---------------------- | ------------------------------------------------------------- | -------------------------------------------------------------------- |
| Unit                   | Pest LaunchSlotInventoryTest                                  | 2 passed; 6 assertions                                               |
| Candidate verification | php deploy/production/content-review/check-slot-inventory.php | Verified 49 candidate slots (48 required); no writes or publication. |
| Static analysis        | PHPStan LaunchSlotInventory                                   | 0 errors                                                             |
| Formatting             | Pint and vp check on changed files                            | passed                                                               |
| Module boundaries      | php scripts/agent/xmod.php                                    | 0 refs                                                               |
| Shell                  | bash -n deploy/staging/bin/build-release                      | exit 0                                                               |
| Exact source CI        | GitHub Actions 51415659535                                    | success                                                              |

## Screenshots

No UI changed. Candidate source inventory is not a rendered or approved website.

## Self-review against the guide

The fixed existing slot definitions are authoritative; ambiguous filename candidates are refused, not selected implicitly.

## Data

No migrations, database writes, media copies, seeders, or provider calls. Source inventory remains pending owner review.

## Speed

One release-time candidate inventory scan; no runtime requests, queries or cache changes.

## Questions and gaps

Private intake, explicit publish/assignment, rights and resource text review and populated staging acceptance remain required. Candidate file existence is not approval to publish.

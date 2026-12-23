## What I did

Recorded an actual isolated recovery rehearsal, including a guarded test-only fixture that builds synthetic records, restores the database and private/public files into a separate target, and compares application-level snapshots. No real backups or credentials are in GitHub.

## Checks

| Check                  | Command / observation                                     | Real result                                                                                                                          |
| ---------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Backup                 | pg_dump custom format and private/public storage tar      | 294 ms; 1,628,434-byte dump and 20,480-byte tar                                                                                      |
| Recovery               | pg_restore, unpack, compare snapshots, index/media checks | 2,236 ms; exact snapshot SHA256 match                                                                                                |
| Schema                 | Migration history                                         | 159 matching migrations                                                                                                              |
| Content and access     | Ordinary application queries                              | Four bilingual records; one owner permission retained                                                                                |
| Storage                | Original hashes and public copy count                     | Two private originals, two public copies, no copy of private note                                                                    |
| Finance                | Read-only empty trial balance                             | Balanced; zero rows; six zero amounts                                                                                                |
| Database index audit   | php artisan db:index-audit                                | Missing foreign-key indexes: 0                                                                                                       |
| Media doctor           | php artisan media:doctor                                  | 49 issues: missing local public/storage symlink and 48 unassigned slots in minimal fixture. No lost/orphaned files or broken copies. |
| Syntax and format      | php -l; Pint                                              | No syntax errors; passed after formatting fix                                                                                        |
| Hosted exact source CI | GitHub Actions 51416926705                                | success                                                                                                                              |

## Screenshots

No interface changed. Evidence is the actual service/database/storage snapshot and recorded timings.

## Self-review against the guide

This is a first-release rehearsal with synthetic data, not production recovery assurance. Media doctor is explicitly not green in the minimal fixture; the unassigned slots are separately addressed.

## Data

Two independent new local PostgreSQL 17 databases and storage directories. No owner database, real client or finance history, or demo seeders. No migrations added, no secret or backup data in the repository.

## Speed

Tiny fixture timing only; does not establish real RPO or RTO.

## Questions and gaps

Retest the actual ARM PostgreSQL 18 staging host and populated finance export, public slots, real backup policy, prior code compatibility and operator recovery procedures before release approval.

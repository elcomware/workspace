# 06 · Checks, screenshots and the report

## Checks: run all of them on the whole repository

Run from the repository root. A task is not done while any of these fails because of your work.

| #   | Command                                                                        | Must show                                                                     |
| --- | ------------------------------------------------------------------------------ | ----------------------------------------------------------------------------- |
| 1   | `vendor/bin/pest --parallel`                                                   | 0 failed (`"result":"passed"` in agent output mode)                           |
| 2   | `npx tsc --noEmit`                                                             | no output, exit code 0                                                        |
| 3   | `vendor/bin/phpstan analyse --memory-limit=2G`                                 | no errors (`[OK] No errors`, or `"result":"passed"` in agent output mode)     |
| 4   | `vendor/bin/pint --test`                                                       | passed (run `vendor/bin/pint <files>` to fix formatting of files you changed) |
| 5   | `npx vp check <every TS/TSX/CSS file you changed>`                             | no errors (use `npx vp check --fix <files>` for formatting)                   |
| 6   | `php scripts/agent/xmod.php`                                                   | `0 refs`                                                                      |
| 7   | `python3 scripts/agent/tokenize.py <every CSS file you changed>`               | `TOTAL {}`                                                                    |
| 8   | `php artisan media:doctor`                                                     | `Media storage is healthy.`                                                   |
| 9   | Fresh install, **only** in the scratch database (see the safe procedure below) | completes without errors                                                      |
| 10  | `php artisan migrate` (on `elcomware`)                                         | your new migrations run; nothing else is reset                                |
| 11  | `php artisan db:index-audit` (PostgreSQL scratch schema after migrate)         | `Missing foreign-key indexes: 0`; exit 0                                      |

### Safe fresh-install procedure (check 9)

A mistake here wipes the owner's development data. Follow these lines exactly, in order:

```sh
php artisan config:clear
export DB_DATABASE=elcomware_freshcheck
export LARAVEL_STORAGE_PATH="$PWD/storage/app/freshcheck"
mkdir -p "$LARAVEL_STORAGE_PATH"/{app/public,app/private,framework/cache,framework/sessions,framework/views,logs}
php artisan db:show | grep -i elcomware_freshcheck   # MUST print a line. If it prints nothing: STOP.
php artisan migrate:fresh --seed
unset DB_DATABASE LARAVEL_STORAGE_PATH
```

Never run `migrate:fresh` when the `db:show` line did not show `elcomware_freshcheck`. The storage
path keeps the files a fresh install creates out of the development storage folder.

The index audit is a read-only PostgreSQL catalog check of the active schema. A non-PostgreSQL database is not a pass. Do not run migrations against the owner's development database from Dot's scratch computer.

Never run a check on only some folders and call it a pass. If a failure is clearly in an area another
agent is working on (the task file says which areas), report it with the file name and leave it.

## Tests you write

Each task lists the Pest tests it needs. In general every feature has tests for:

- the business rule (e.g. debits equal credits; a closed period refuses postings),
- permissions (a user without the permission is refused, on the server),
- organisation isolation (organisation A can never read or change organisation B's records),
- the seeder being idempotent (running it twice gives the same counts).

Put module tests in `Modules/<Name>/tests/Feature/<Something>Test.php`.

## Screenshots

For every screen you created or changed: light and dark, at 1440, 1180 and 390 px wide. Save them in
the folder the task names, with an `index.html` gallery that shows them side by side with captions.

Look at every screenshot yourself before you report. Fix anything that is:
misaligned, clipped, overflowing, empty without explanation, in the wrong language style (see 04),
using a native select, a centred table column, an ISO or US date, a raw acronym, or a colour that does
not come from tokens.

## The report you hand back

Write it to `.agent/board/reports/<task>.md` (for example `T01.md`), then follow the steps in
`.agent/board/README.md` (message, state `ready-for-review`, wait). Use exactly these sections:

```
## What I did
One short paragraph, then a list per task step: what changed and where (file paths).

## Checks
| Check | Command | Real final output line |
(all ten checks from 06; paste the real output, do not summarise as "passed")

## Screenshots
Path to index.html, and the list of screens covered.

## Self-review against the guide
For 03, 04 and 05: list anything that still does not follow the guide, with the file.

## Data
Migrations added, seeders changed, what was run on `elcomware` and on `elcomware_freshcheck`.

## Speed
Indexes added (and the query each one serves), query counts from your tests for each page, what runs
in a queue, what is cached and what forgets it. Write "none" for any that do not apply.

## Questions and gaps
Anything you could not do, anything that needs the owner or an accountant to decide.
```

Never write "all checks pass" unless the table above shows it with real output.

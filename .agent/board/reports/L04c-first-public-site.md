## What I did

Added a read-only preview and explicitly confirmed initial bilingual site setup. Uses normal Publishing and Media actions. Existing compatible setup is preserved, partial setup is refused. Updated the first-run operator and public content review instructions.

## Checks

| Check                  | Command                                        | Observed result         |
| ---------------------- | ---------------------------------------------- | ----------------------- |
| Focused SQLite         | Pest: first site, drafts and media             | 5 passed; 87 assertions |
| Focused PostgreSQL 17  | Same three files; fresh isolated test database | 5 passed; 87 assertions |
| Scoped static analysis | PHPStan: action, command and provider          | 0 errors                |
| Formatting             | Pint: changed PHP files                        | passed                  |
| Module boundary        | php scripts/agent/xmod.php                     | 0 refs                  |
| Exact source CI        | GitHub Actions 51407994540                     | success                 |

The workflow ran the repository-wide gates. Local evidence is focused, not a second full-suite claim.

## Screenshots

No screen changed. The entry point is the operator command; both content and media preview commands were run after synthetic site setup.

## Self-review against the guide

No UI or localization keys changed. The target hostname and exact company slug follow the approved first-launch plan. Initial display formats remain editable.

## Data

No new migration or seeder. All local tests used isolated SQLite and PostgreSQL; no owner data was used. No publication or external messages.

## Speed

No new indexes, cache, or hot-path queries. This is a one-time operator action.

## Questions and gaps

Actual ARM artifact, PostgreSQL 18 and private staging remain unverified. Real draft and asset application, publication, and owner approval are separate deliberate steps.

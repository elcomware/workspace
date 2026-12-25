## What I did

Implemented queued, private certificate issuance from immutable learner completion records, with explicit manager approval. The original verified evidence snapshot is frozen in the credential. Identical issuance and retries reuse the same credential; worker failure is visible and retryable. The worker generates an actual landscape A4 PDF, stores it privately, pins SHA-256 and byte count, refuses unsupported font/script text rather than corrupting a name, and does not overwrite a ready certificate. Learners use the same account portal; exact owner-only download remains available after access is suspended. A correction to qualifying evidence flags the old certificate for review; it is a historical copy, not a fresh award.

Built-in design uses Inter OFL-licensed fonts, high-resolution GD rendering (300 dpi), actual Elcomware mark, cream/obsidian/gold palette and compact tagline aligned directly under the name for the configured Elcomware organization. Other organizations receive neutral issuer-name-only layout. Environment variable names for configured brand: `LEARNING_BRAND_ORGANIZATION`, `LEARNING_BRAND_NAME`, `LEARNING_BRAND_TAGLINE_EN`, `LEARNING_BRAND_TAGLINE_FR`. English/French template only; no fabricated seal, signature or accreditation.

## Checks

| Check          | Command                                                                               | Real final output line                                                                                               |
| -------------- | ------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Focused SQLite | `vendor/bin/pest Modules/Learning/tests`                                              | `{"tool":"pest","result":"passed","tests":23,"passed":23,"assertions":547,"duration_ms":5537}`                       |
| PHPStan        | `vendor/bin/phpstan analyse --memory-limit=2G`                                        | `{"tool":"phpstan","result":"passed","errors":0}`                                                                    |
| PG focused     | `vendor/bin/pest Modules/Learning/tests`                                              | `{"tool":"pest","result":"passed","tests":23,"passed":23,"assertions":547,"duration_ms":9197}`                       |
| PG upgrade     | `php artisan migrate --force` on previous seeded scratch schema                       | `2026_12_25_230000_create_learning_credentials .. 10.92ms DONE`                                                      |
| FK indexes     | `php artisan db:index-audit`                                                          | Missing foreign-key indexes: 0                                                                                       |
| Media          | `php artisan media:doctor` isolated seeded scratch storage                            | Media storage is healthy.                                                                                            |
| Build          | `npm run build:ssr`                                                                   | exit 0                                                                                                               |
| PDF            | `pdfinfo` actual French/English downloaded artifacts                                  | 1 page each, 842 x 595 pts (A4), PDF 1.4                                                                             |
| Checksum       | `sha256sum` French branded download                                                   | `56cfe04d26c7b3971c08e8460e73125eed3448137298af123be1ac40070b10ed` (627717 bytes; matches app)                       |
| Checksum       | English neutral download                                                              | `77e4c74b51cde7b154a3d6c332db8769ee283ce3839ac949754f22f4e9b478d8` (648928 bytes; matches app)                       |
| Full suite     | `vendor/bin/pest --parallel --processes=4`                                            | `{"tool":"pest","result":"passed","tests":1144,"passed":1020,"assertions":22765,"duration_ms":102224,"skipped":124}` |
| TS             | `npx tsc --noEmit`                                                                    | exit 0                                                                                                               |
| Pint           | `vendor/bin/pint --test`                                                              | rechecked before push                                                                                                |
| Frontend       | `npx vp check`                                                                        | Repository-wide formatting and lint check repeated after formatting this report.                                     |
| Boundary       | `php scripts/agent/xmod.php`                                                          | 0 refs                                                                                                               |
| Tokens         | `python3 scripts/agent/tokenize.py resources/css/design-system/learning-evidence.css` | TOTAL {} dry run                                                                                                     |
| Locale         | `php scripts/agent/build-translation-catalogues.php`                                  | 6730 keys each; consistent                                                                                           |

## Screenshots

Private gallery `storage/agent-review/learning-L6b1/index.html`: real credentials issued by manager, worker built PDFs, requested by learner, returned exact original file verified against checksum. Actual English neutral and French branded A4 output rendered and inspected (including accented synthetic name Élodie Dɔŋ). 24 responsive EN/FR light/dark 1440/1180/390 certificate record views with no page errors or horizontal overflow. PDF artifacts and screenshots stay out of the public repository.

## Self-review against the guide

03 shared panels and dark modal, muted gold/cream layout, restrained credential header; 04 native EN/FR labels and frozen content locale; 05 explicit issue, worker state, retry, private download, file checksum. Immutable raster print PDF is not selectable-text/tagged; accessible HTML record remains available. Document Studio custom editable certificate templates, public verification, withdrawal/reissue/retention and transcript are next slices.

## Data

One additive credential table, exact tenant completion-record and actor FKs, version/reference uniqueness, private storage under dedicated learning-certificates key prefix. No owner database changes or real learners. Failed render test retries and preserves reference; ready state cannot mutate. Queue worker receives only the numeric credential ID, not learner details. Existing media doctor ignores the separate nonnumeric private prefix.

## Speed

PDF generation is queued (sync only in browser test); one bounded job produces one landscape sheet, exact private bytes. Page projections return only metadata, no PDF base64. Download reads bounded generated PDF and checks SHA-256. Polling only while a credential is preparing. No new persistent cache.

## Questions and gaps

Credential verification route, explicit withdrawal/supersession/reissue and transcript/records register remain. Course delivery, paid entitlement and operational retention/backup remain. No live deployment or real external providers.

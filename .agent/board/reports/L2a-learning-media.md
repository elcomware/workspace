## What I did

Implemented native private learning file selection using existing Media infrastructure, without a new storage provider or a second media system. Authors may store worksheets, documents, audio, video or other approved files and add localized captions/transcripts. External resource links remain independently supported.

- Private restricted learning space declared in the Learning module, with explicit idempotent access-admin setup for existing tenants.
- Shared Media picker now accepts the exact library identity, not just a matching name; its normal behavior remains unchanged elsewhere. Learning uses the modern compact controls and localized text.
- Native references are resolved by the server through the existing permission-aware Media contract. Draft and release attachment references pin exact media versions, with independent historical release attachment retention. User-supplied asset/version IDs cannot substitute another file.
- Additive PostgreSQL media attachment type constraint extension allows the two Learning morph aliases. This was necessary after PostgreSQL caught the missing type; no prior migration was modified.
- Tenant-specific indexed media-space lookup avoids loading every project space. Existing conflicting non-Learning or public space codes are rejected rather than adopted or modified.

## Checks

| Check                 | Command                                                                         | Real final output line                                                                                              |
| --------------------- | ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| Full Pest             | `vendor/bin/pest --parallel --processes=4`                                      | `{"tool":"pest","result":"passed","tests":1133,"passed":1009,"assertions":22315,"duration_ms":97758,"skipped":124}` |
| Focused PostgreSQL    | `vendor/bin/pest Modules/Learning/tests`                                        | 12 passed, 97 assertions                                                                                            |
| TypeScript            | `npx tsc --noEmit`                                                              | Exit 0                                                                                                              |
| PHPStan               | `vendor/bin/phpstan analyse --memory-limit=2G`                                  | `{"tool":"phpstan","result":"passed","errors":0}`                                                                   |
| Pint                  | `vendor/bin/pint --test`                                                        | `{"tool":"pint","result":"passed"}`                                                                                 |
| Frontend              | `npx vp check`                                                                  | 1420 formatted; 580 lint clean                                                                                      |
| Module isolation      | `php scripts/agent/xmod.php`                                                    | 0 refs                                                                                                              |
| CSS token audit       | `python3 scripts/agent/tokenize.py Modules/Learning/resources/css/learning.css` | TOTAL {} dry run                                                                                                    |
| Fresh scratch install | PostgreSQL `migrate:fresh --seed` after elcomware_freshcheck guard              | Exit 0                                                                                                              |
| Media doctor          | Scratch `php artisan media:doctor`                                              | Media storage is healthy.                                                                                           |
| Index audit           | Scratch `php artisan db:index-audit`                                            | Missing foreign-key indexes: 0                                                                                      |
| Owner database        | Not run                                                                         | No owner database touched                                                                                           |

Client and SSR build succeeded. Translation catalogues contain 6532 keys per locale. PostgreSQL initially rejected the new attachment alias; the dedicated additive migration resolved this, then the full focused PostgreSQL run passed.

## Screenshots

Actual browser evidence: `storage/agent-review/learning-L2-native/` (private owner evidence archive). Four screenshots: English media picker and authored native file, French interface mobile dark resources and picker. Created synthetic course and lesson, provisioned media space, uploaded a synthetic diagram using the actual authorized media endpoint, selected it through the real picker, set caption and transcript, saved/reviewed/published. Zero browser page errors and zero horizontal document overflow. No real files or learner data used.

## Self-review against the guide

Existing connected tabs, cream/chiseled surfaces, compact controls, scope-specific picker and source/target content. Media picker text now comes from translation keys. The actual native media file and immutable release reference are functional; learner-facing playback and download must not use the staff media URLs and are intentionally not exposed yet.

## Data

Additive constraint migration in Media; Learning space provisioning is explicit for existing tenants and included in the platform's existing synthetic media-space seeder. Previous attachments are preserved. No production records, secrets or owner data touched.

## Speed

Exact organization/key lookup for the single library, bounded 20 native files and 20 external links per translation, one batch asset check on release, capped at 100 distinct native versions per release. No server fetch of external URLs and no new file storage implementation. No new queues or cache.

## Questions and gaps

This is L2a authoring and immutable native references, not full learner media delivery. L3 entitlement, L4 authorized player with exact pinned private bytes, L5 assessments, L6 credentials and L7 operational acceptance remain. Paid provider activation stays separate.

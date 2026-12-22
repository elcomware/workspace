# T14 · Resolve each Document Studio project media space once per request

## What I did

`Modules/Documents/app/Services/DocumentsDashboardData.php` now reuses the existing
organization-scoped media-space result for all visible documents in the same project during
one Studio response. Only documents already selected for that user can trigger a lookup.
There is no shared or persistent cache and no permission or media access change.

`Modules/Documents/tests/Feature/DocumentStudioMediaLookupTest.php` checks repeated lookups,
shared-space fallback, same scope IDs across organizations, staff-only record visibility, and
a fresh result after archiving a library.

## Checks

| Check                          | Command or evidence                                                         | Real outcome                                                                                                                                                                                                           |
| ------------------------------ | --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Baseline                       | New regression on original query path                                       | `Failed asserting that 20 is identical to 1.`                                                                                                                                                                          |
| SQLite                         | Documents Media Lookup, History Limit, Handoff and Stationery feature tests | 6 passed, 244 assertions, 2272 ms                                                                                                                                                                                      |
| PostgreSQL                     | Same feature tests on fresh disposable PostgreSQL                           | 6 passed, 244 assertions, 2973 ms                                                                                                                                                                                      |
| Format and PHPStan             | Scoped Pint and PHPStan on service and new test                             | Pint passed; PHPStan 0 errors                                                                                                                                                                                          |
| Whitespace                     | `git diff --check -- <changed paths>`                                       | Exit 0                                                                                                                                                                                                                 |
| Actual Chromium and PostgreSQL | `bash workspace-resume-evidence/run-document-media-space-memo-qa.sh`        | The attachment picker loaded the same authorized project space and logo over HTTP 200. Version 25 restored, Back/Forward kept the unsaved body, saving wrote v31 and reopen preserved it. Zero browser errors; exit 0. |

## Screenshots

The existing six-item version history after the media regression walk is captured in
`workspace-resume-evidence/document-media-space-memo-verify/document-six-version-window-1440.png`.
No visual design changed; the attachment HTTP request is recorded in the accompanying QA
log.

## Self-review against the guide

There is no new permission, file exposure, cache service, UI, or media classification.
The original resolver still handles private, shared and unavailable spaces. Same project IDs in
other tenants did not affect lookup. Staff still saw only their own allowed draft; a request to
the other organization's screen received 404.

## Data

No migrations or seeder changes. A disposable PostgreSQL fixture used synthetic projects,
documents and revisions; no owner's database or assets were edited. The test archives a
synthetic library and explicitly verifies the following response does not reuse its old code.

## Speed

| Same shaped service fixture       |        Before |         After |
| --------------------------------- | ------------: | ------------: |
| Visible documents / revisions     |      21 / 121 |      21 / 121 |
| Total SQL queries                 |            43 |            23 |
| Project media-library SQL queries |            21 |             1 |
| Uncompressed Studio props         | 141,724 bytes | 141,724 bytes |

A separate same-project resolver comparison made 20 calls without the memo versus one with it,
with values equal in both cases. No production latency claim is made.

## Questions and gaps

The memo reduces duplicate lookups when documents share a project; it does not batch distinct
projects. Existing media endpoints still enforce their normal scope.

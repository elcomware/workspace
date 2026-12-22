# Google Drive · Distinguishable documents

## What I did

The file picker and its confirmation now show the published Website Media title, original filename
and localized size. If even that display text collides, add the version reference to the matching
entries. Upload still uses the exact selected immutable source and original filename. Also split
the request helper so a body can only be sent on POST.

## Checks

SQLite and PostgreSQL: 11 tests passed / 140 assertions each. Whole npm format/lint checked 719/401
files with no warnings or errors. TypeScript, build, scoped PHPStan and Pint pass. Added a
duplicate-filename test proving the selected second file's bytes reach the fake provider and a
minimal real OOXML Word ZIP likewise stays binary without Google Docs conversion.

## Screenshots

Actual Chromium EN1440 and EN/FR390 test passed. Both same-name PDFs had different visible titles;
choosing the Volunteer version showed that same name in confirmation and the corresponding
version ID was sent once. The fake uploader verified those exact bytes. French labels were loaded
from the proposed catalogs in a disposable fixture; see `copy-confirm-fr390.png`. No JavaScript
errors or horizontal overflow.

## Self-review against the guide

No extra network operation during selection. The French locale for the original slice was already
staged; the four added translations are in the correction locale map. Test-only strings remain
in isolated fixtures. Cancellation closes the chooser before dispatch. Once My Drive receives an
upload it cannot be recalled by closing or disconnecting Workspace.

## Data

The title and size come from the already authorized published record; private source and
destination credential gates are unchanged. Only the immutable selected version identifier and
expected connection revision travel in the POST. Files currently published with the same original
name remain separate source records.

## Speed

No additional selection or provider queries. Duplicate detection is bounded by the existing
50-document picker cap.

## Questions and gaps

No live Google account, no real upload, no claim of live consent. Existing deployment setup and
explicit reconnect-on-expiry requirements still apply.

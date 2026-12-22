# T11 · Private project branding

## What I did

Added an optional per-project client logo and cover in Client spaces. Staff select ready raster
images from the root Branding folder of that project’s private Media library. The same logo and
cover appear for its reader and approver grants, separately from any other project for the same
client. Both selections can be removed independently. The current Media item does not silently
replace the version chosen for the client. Concurrent form changes fail explicitly instead of
overwriting a newer revision.

## Checks

- Regression red: project branding route returned 404 before implementation. Final full Portal
  feature scope passed locally on SQLite and disposable PostgreSQL: each 7 tests / 601 assertions.
- Scoped PHPStan passed with zero errors, Pint and TypeScript passed.
- Exact app build 86865 was isolated; all 15 feature source hashes and build manifest
  `e30c2a2d6ef2d6b0264357b3965e2538e27646a03540f4dc9bd9fbb7cce1469b` matched before the
  subsequent authoring-label polish. Chromium exercised real staff select/save/remove, inert staff
  preview, true client read, same-account project isolation, and current role denials. At 390px the
  existing message and support actions stayed above the cover. No horizontal overflow or browser JS
  errors. Removed cover immediately returned 404 while the logo remained. Final build 66342
  repeated that complete workflow with all 15 source hashes matched (asset manifest
  `a8cc0ce6b95c0a0040037e7422ef68faf41d5ea71f2db5ac10daf29407dc6984`). Browser assertions and
  visual inspection confirmed distinct labels for Client logo and Project cover, with the HelpTip
  centered beside the project name rather than taking up a separate row.
- A separate real PostgreSQL wait verification found that a preloaded User could retain its old
  verified state while waiting to save. The write now reloads current user identity after the
  branding lock, before checking permissions. In both observed interleavings (membership suspended
  or email verification withdrawn before releasing the lock), the corrected contender returned
  403, selected logo and revision stayed unchanged, and no additional audit record was created.
  The regression failed before the correction and passed after it. The full Portal scope passed
  7 tests / 604 assertions on each SQLite and PostgreSQL, scoped PHPStan reported zero errors, and
  Chromium repeated the full 1440/390 workflow with unchanged verified build 66342 assets.

## Screenshots

Synthetic-only captures in the QA evidence: `branding-staff-en-1440.png`,
`branding-preview-en-1440.png`, `branding-client-fr-390.png`, and `branding-removed-fr-390.png`.
Refreshed against build 66342; exact result: `final-browser-66342.log`.

## Self-review against the guide

The project is resolved before management data disclosure. Staff require Portal management (including
existing Access override) and canonical Media library access for selecting or opening image bytes.
Existing Delivery-only staff preview remains inert and cannot bypass Media denial. Clients require the
existing current exact active project grant; each endpoint serves only its configured slot, never
asset/version IDs or external/storage URLs. Assets must belong to the exact active project Media
library and root Branding folder, pass clean checks and have a ready private WebP rendition; no SVG,
original or public fallback. Outputs are inline and private/no-store with nosniff. Untouched or
unavailable selections use the existing neutral project layout.

## Data

Additive composite organization/project and organization/version foreign keys protect the scope.
The ordinary Media project attachment tracks pinned versions. Revocation, removal or a no-longer
eligible asset is checked on each image request. The audit records changed slot actions, not names
or paths. The rollback drops branding and only its dedicated project attachment collections.
No real account, project, external file, email, dependencies, or workflow changes.

## Speed

The staff picker returns the most recent 50 eligible current versions per slot. Client views get only
two authorized slot URLs or null; the cover is used only in Summary, as a bounded 640px raster, and
the logo uses 320px at most. Private images deliberately are not cached after access revocation.

## Questions and gaps

Staff use existing project Media management to place a raster in Branding and wait for a ready
rendition. This slice does not add a new upload workflow, public image URLs, a branding palette,
or unrelated client record data.

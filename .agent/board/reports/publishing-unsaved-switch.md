# Page Builder · Warn before switching with unsaved changes

## What I did

Choosing another page in the Page Builder picker now prompts only if the local editor has unsaved
changes. Keep editing, Escape, and the close action leave the current page and draft intact.
Switch page uses the same existing GET; it does not save, publish, erase the stored draft or
write anything. Clean pages still switch immediately.

## Checks

Whole npm check passed (731 formatted / 404 linted, zero warnings or errors), whole TypeScript and
production build passed, and existing Publishing suites passed in SQLite (13 tests / 442
assertions). Actual browser used synthetic pages and deliberately blocked the editor's existing
session draft storage to reproduce the risk.

## Screenshots

Chromium at EN1440 and FR390 dark verified dirty warning, safe default focus, Cancel and Escape
with focus restored, real existing Save persisted after reload, and an explicit switch left the
previous saved content unchanged. The run observed exactly one mutation, the explicit Save draft,
and no JavaScript errors or overflow. See `switch-warning-en1440.png`,
`switch-warning-fr-dark-390.png`, and `chromium.log`.

## Self-review against the guide

Reuses the workbench’s compact dialog and existing buttons; after the real browser exposed a
focus gap, Keep editing is focused after open and dismissal restores focus to the existing
picker. The four French keys form a separate map. No route, workflow, data model or shared
component styling changed.

## Data

No additional persistence. The warning uses the exact existing local-versus-saved comparison.
It does not claim that preview, local draft retention or saving changed. The browser fixture
and all writes were synthetic and temporary.

## Speed

Zero extra server calls for the warning, cancelling or pressing Escape. A clean or confirmed
switch uses the one existing navigation GET.

## Questions and gaps

One-file patch applies after the accepted workbench entry slice; it does not replace or amend
its backend or UI catalog. This guard covers page-selector switches, not opening another workspace,
New page, browser Back, reload, or closing a tab. There is no new draft recovery guarantee.

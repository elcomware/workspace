# T15 · Shared editor and preview localization

## What I did

Translated the shared rich editor’s formatting controls, style and merge-field menus, source and
focus modes, link validation and word count. Preview size controls and zoom now use the current
language, including assistive labels, help and percentage text. The help tip accepts an optional
accessible name; other callers keep their current behavior.

## Checks

- The existing catalogue regression detected 59 unique missing keys before the dictionaries were
  updated and then passed with 3 tests and 12 assertions on isolated SQLite. Scoped formatting,
  lint, whitespace, test Pint and the repository TypeScript check passed.
- Actual French Chromium walkthrough after the combined client build, on a fresh isolated
  PostgreSQL application: translated paragraph and field options; applying bold formatting; raw
  merge token preserved in source mode; translated invalid-link warning; both fit buttons; keyboard
  zoom and localized percentage; accessible preview help. No horizontal overflow at 390 px or page
  errors. No existing draft was edited, saved or sent.

## Screenshots

Captured the actual French editing surface at 390 px and preview at 390 px and 1440 px. Shortened
the visible French merge-field prompt to « Champ » after inspecting the first phone capture, then
repeated the live walkthrough. The full accessible name « Insérer un champ de fusion » remains.

## Self-review against the guide

The shared controls translate their own labels only. Editor commands, style codes, merge tokens,
keyboard shortcuts, format settings and document geometry are unchanged.

## Data

No migrations or changes to saved content. The walkthrough used a synthetic unsaved document.

## Speed

No new dependencies, data requests, or queries.

## Questions and gaps

Built-in starter sample titles, body text and closings are separate from interface copy. This
change deliberately does not translate authored or stored document content. Only Chromium was
verified for this pass.

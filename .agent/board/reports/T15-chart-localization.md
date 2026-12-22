# T15 · Shared chart localization

## What I did

The shared chart uses the current language for its keyboard prompt, default today marker, period
heading, empty state, and chart/data toggle. The keyboard prompt appears only in chart mode.
Caller-supplied marker labels, chart values, and chart-mode keyboard behavior are unchanged.
The data table is a named, focus-visible scroll region. Opening it moves focus there; closing it
returns focus to the toggle. Chart keyboard handlers do not intercept native table scrolling.

## Checks

- Added the shared chart to the existing English/French catalogue regression. Before adding the
  dictionary keys, it reported exactly the five intended missing chart strings. With both
  dictionaries updated, isolated SQLite verification passed: 3 tests, 12 assertions.
- Scoped formatting, lint, and whitespace checks, repository TypeScript check, and the translation
  test's Pint check passed.
- Actual Chromium on the isolated PostgreSQL application: English and French keyboard prompt and
  data toggle, arrow-key navigation, French period heading, identical numeric dataset in both
  languages, no page errors or horizontal overflow at 390px. Client and SSR build passed.
- Isolated Chromium fixture for the follow-up focus change: at 390 px, one named region received
  visible keyboard focus, ArrowDown and ArrowRight scrolled 40 pixels each, Tab advanced to the
  toggle, and Space closed the table and kept focus there. Tab then continued to the next control.
- Final actual Chromium/PostgreSQL walkthrough on rebuilt app: keyboard opens named scroll
  region, ArrowDown scrolls, Tab reaches toggle, Space closes with toggle focus; identical
  numeric values in English and French, no overflow at 390 px and no page errors.

## Screenshots

Captured actual French data view at 390 pixels in the private verification environment.

## Self-review against the guide

Shared labels are localized and scroll focus is explicit, without changing chart geometry or data.

## Data

No migrations or changes to real records; the walkthrough used only synthetic test notes.

## Speed

No new queries or dependencies.

## Questions and gaps

Host deployment and wider browser-engine coverage are separate.

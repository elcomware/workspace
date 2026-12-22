# M2 · Strategy navigation, plan header and status language

## Scope

Actual French browser review showed an otherwise localized shell with English contextual Strategy navigation, header labels and badges. Translate only generated UI words and known enum labels. Preserve authored plan titles, canonical statuses, switcher stage codes, URLs and task data. No change to financial or workflow behavior.

## Acceptance evidence

- Browser red on seeded isolated PostgreSQL: French heading rendered but contextual nav aria label was still "Direction navigation" and tab labels were English.
- Green after change: actual account-menu FR switch; eight contextual entries and accessible nav label localized, visible status badge "En retard", authored plan title "Better work for institutions" unchanged. English restored via the same account menu.
- Inspected the actual 1440 px rendered screenshot. The first translated header wrapped actions, so shortened elapsed progress to "32 % écoulés"; rebuilt, reran the browser and confirmed the one-row header with both buttons visible.
- Translation key coverage includes Strategy navigation and status components. The shared formatter handles localized percent spacing.
- Durable browser regression: scripts/agent/strategy-localization.mjs uses only a loopback seeded synthetic workspace and real account-menu switching. Requires local Chromium and the browser test dependency installed separately.

## Remaining

This is not acceptance of every Strategy subview. Generated decision descriptions, indicator subtitles, standard perspective labels/questions, modal text, all remaining deeper controls, mobile and dark-mode views are separate M2 slices. Preserve authored titles and names rather than translating stored user content.

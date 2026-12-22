## What I did

Fixed the shared native Editor modal layout: Tailwind reset browser margins, leaving editors in a corner. All shared Editor forms now use an explicit class and theme tokens for centered, bounded, scrollable native dialogs, including screens outside the Operations wrapper. Existing native focus and Escape behavior remains. Generic controls and error fallback use the shipped English/French locale.

## Checks

| Check              | Command                                                                | Real final output line                                                               |
| ------------------ | ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| TypeScript and SSR | npm run types:check && npm run build:ssr                               | exit 0, build 48717                                                                  |
| Chromium desktop   | actual procurement workflow, assert modal center both axes             | PASS actual synthetic draft→submit explicit reviewer→review approval, no JS/overflow |
| Chromium phone     | actual Governance editor at 390, check gutter, French controls, Escape | PASS create → actual history → FR completion, no JS or overflow                      |

Repository-wide gate pending.

## Screenshots

Private synthetic captures procurement-reviewer-picker-en-1440.png and review-dialog-fr-390.png, visually inspected. Desktop modal centered, phone modal fits within gutters. Review calendar screenshot demonstrates the standalone shared editor class.

## Self-review against the guide

No custom modal substitute or change to submission authorization. Existing native semantics remain. Other independent screen-specific modal implementations are outside the slice.

## Data

No migrations, seeders or owner data.

## Speed

No changed queries, cache or queue.

## Questions and gaps

Long forms and broader shared Editor consumers still merit integrated dark/viewport testing; the component now has a bounded scroll area rather than overflowing.

# Living workspace navigation and purposeful states

## What I did

Used existing workspace colours for decorative small navigation glyphs, preserving existing links, permissions, selection and collapsed groups. Delivery portfolio metrics show the real active filter and state-based ring/icon colours. Sales distinguishes filtered from true empty and offers one permission-gated create action. Marketing exposes an honest no-campaign/filtered empty state and real overdue warning.

## Checks

TypeScript, formatter and full frontend check passed; SSR/client builds passed after setting the isolated PHP runtime PATH. Hosted checks and exact revision review remain required before merge.

## Screenshots

Disposable PostgreSQL browser pass on desktop Delivery/Sales/Marketing and French 390px light/dark; rechecked actual active filter interaction, no horizontal overflow and no browser errors. No external traffic. Actual filtered search restores rows through Clear filters; synthetic Inertia empty props verified manager exactly one create CTA and non-manager none.

## Self-review against the guide

All colours use workspace and semantic tokens, selected navigation and compact cards retain the established chiselled style. Icons are decorative; accessibility names, routes and permission gates remain unchanged.

## Data

Synthetic test fixtures only. No migration, new stored fields, rate changes or external credentials.

## Speed

No queries or new initial network calls; existing icon library and palette.

## Questions and gaps

Verify all remaining workspaces and hosted full checks. Synthetic empty props are not a substitute for server-side role verification. This is not a whole-app readiness claim.

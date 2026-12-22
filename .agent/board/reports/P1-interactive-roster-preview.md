# P1 · Interactive roster preview

## Scope

An authorised People manager can inspect dated employee, team, unit/descendant or organisation scope and proposed managers from Performance. No review is created by preview.

## Implementation

- Secondary contextual action beside New annual review, retained view URL and back action, no duplicate navigation.
- Shared date, combobox, checkbox, buttons, help tip and responsive table; compact filter and summary row top-aligned, no added palette or new components. Short EN/FR labels and existing light/dark tokens.
- Real endpoint requests with no-store and abortable stale responses; date changes reset scope, scope changes clear stale selection, explicit loading, empty, error and retry. Historical reporting lines remain unconfirmed. No arbitrary peer selection.
- Show actual people, unit, manager proposal and source; count unresolved proposals. Use the shared searchable, filterable, paginated register and keep current permission boundaries.

## Verification

- Actual browser failed before implementation because the roster action did not exist.
- After visual refinement, actual isolated Chromium production client and SSR, 12 EN/FR × 1440/1180/390 × light/dark views, no horizontal page overflow. Inspected desktop and phone; removed repeated headers and nested stat panel to bring rows higher.
- Actual seeded individual Kofi, unit and descendants, actual team, historical and current dates, real no-response error with no stale rows, retry recovery passed. No real staff records or review creation.
- Existing annual review regression passed all 12 combinations and an actual synthetic create, evidence, three assessments, moderation, release and acknowledgement. Frontend formatting/lint, TypeScript and production client/SSR build passed. Hosted exact checks and independent review required.

## Remaining

Persist confirmed assignments and explicit override reasons before launch; P2 template work and P5 actual batch/collective launch remain open. Preview neither assigns peers nor creates an appraisal. This does not certify full P1 or M2.

# Roles and permissions — owner visual correction

## Outcome

Applied the approved 04-Roles-and-permissions reference to the actual role interface: one compact heading with icon, a short role navigator and create action, dense role matrix with real resource symbols, inline filters and legend, clear chiseled separators and compact inspector sections instead of nested oversized panels. The selected permission still shows its full code, description, access state and assignments. Domain and search, edit/review/confirmation, independent permission-authority checks, and audit/history are unchanged. All registered operations remain present; concise localized captions and accessible full column labels permit 13 action columns plus Resource on desktop. The old module-wide permission group is still present in this **visual-only** change; the owner has separately directed that it be eliminated by converting every remaining resource, not renamed or hidden.

## Verification

The actual Chromium app was reviewed in six states at 1440, 1180 and 390 pixels (English and French, light and dark). Desktop header 52 px, phone 70 px; role rows 41 px; matrix rows 40–56 px; 14 columns including Resource. At 1440 all columns fit 683/683 px with no clipped captions; the phone uses a table-local scroll with sticky resource column and no page overflow. No client errors. Actual role edit, review, confirm and restoring the synthetic reader role exercised; reader could view course access but not mutate it. No authorization behavior changed.

Full local SQLite 1,070 passed, 25,255 assertions, 140 skipped (1,210 total), before final French short-caption-only adjustment; focused final translation tests 6/106, catalogue consistency (7,526 EN/FR), TypeScript, SSR/Vite, VP, 11 navigation/resource tests, module boundaries and token scan passed. Actual six screenshots inspected using the synthetic local dataset. No deployment or external side effect.

## Remaining

The canonical-only resource/action migration is a separate required release gate. The owner explicitly confirmed there are no permanent accounts, so old broad grant records, runtime compatibility paths and the old matrix section must be removed after the remaining actual resource routes are converted and verified. No fake permissions or data are shown.

# T15 — Payroll month selection

## Change

Use the shared DateField in month mode for the visible payroll period selection. The localized label uses the existing month/year formatter; the native input and canonical `YYYY-MM` value are preserved. The default date/day mode remains unchanged, and All periods/Current month retain their semantics. No payroll calculations, dates, rates or persistent records changed.

## Verification

- Actual isolated browser FR/dark 390 px with browser locale en-US: before, the native month field had canonical `2026-12` but no app-localized visible date control. After, the visible label correctly reads `déc. 2026`. Changing to canonical `2026-11` displays `nov. 2026`; All periods clears and Current month restores. No unexpected network writes or page errors. Screenshot visually checked.
- Build, SSR, TypeScript and scoped formatting passed. Exact source `f42569e9270928cbbb22d4c758f65137fb8442a8`: [hosted CI](https://github.com/elcomware/workspace/actions/runs/51338110414) completed successfully.

## Limit

The native month picker itself remains under the browser/operating system locale. This verifies the application's displayed month and existing period-selection state; no claim about every browser-native popup or payroll computation.

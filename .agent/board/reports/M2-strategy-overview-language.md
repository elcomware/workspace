# M2 · Strategy overview generated content language

## Scope

Follow the contextual navigation/status localization. Translate generated decision descriptions, standard balanced-scorecard perspective names/questions, indicator captions, objective counts and progress captions. Preserve entered plan/objective/initiative/review names, custom perspective names/descriptions and stored statuses.

## Changes

- Decision read model returns typed reason data (progress/confidence, paused state, plan progress or agenda count) instead of English sentences. Frontend localizes the generated copy using shared locale formatter and pluralization.
- Known default perspective code/name pairs use the local language; a custom name stays as entered and uses its authored description rather than being relabeled. Remove duplicate objective count fallback.
- Keep link destinations, canonical status and authored values unchanged.

## Verification

- Backend red: decision reason was a string, so typed reason property did not exist. Green verifies reason type, confidence/progress, unchanged authored title in French. Direction workspace and translation key files: 12 tests, 93 assertions passed.
- Actual seeded PostgreSQL browser En→Fr and back: contextual navigation remains localized; new decision captions and default perspective question/name observed in French, status badges remain translated; authored plan title unchanged. Rendered 1440 px screenshot reviewed, compact header remains one row.
- Existing browser regression extended to assert decision/perspective text, no stale English captions and authored title. Production SSR build, frontend check/typecheck and PHPStan passed.
- Full exact candidate CI required.

## Remaining

Remaining Strategy map/detail/control translations, actual mobile/dark workflow acceptance and other workspaces are separate slices. Do not translate authored names or units merely because seed data is English. No claim that all Strategy or T15 screens are done.

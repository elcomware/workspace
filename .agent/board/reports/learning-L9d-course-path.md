# L9d — Real learner course path (reference 10)

## Scope

The existing Course outline link now opens a distinct, meaningful course-path overview, instead of rendering the course root as if it were a lesson. Default course resume remains the existing authorised next-lesson behavior.

## Implementation

- Reuse the already authorised frozen course root and its published learner-facing summary and outcomes. Server adds the actual grant term, next required accessible lesson and next scheduled session within that exact grant and offering only for the root view. Session detail is linked, not disclosed as a raw meeting URL. No invented instructor, timeline or content.
- Real cover, title, progress, compact resume and language controls form the hero. The actual collapsible curriculum has colour-coded node roles, real per-group descendant completion counts and existing locks. The right rail offers next lesson, actual upcoming session, and existing completion evidence; missing outcomes or upcoming events remain honest.
- The lesson heading returns to the proper course root without losing the selected content language. Opening a lesson still uses the existing scoped backend gate, not just the UI state.

## Verification

Red: missing course-path projection (72 assertions). Focused PostgreSQL learner test passed 196 assertions after implementation; session tests prove the selected French session and absence of private join URL or another offering's session. The full PostgreSQL suite passed 54 tests, 2,778 assertions, zero missing FK indexes. Full SQLite: 1,028 passed, 23,596 assertions, 138 skipped. PHPStan, Pint, Vite+, types, SSR and module boundaries passed.

Actual PostgreSQL-seeded browser ran the path, real resume into remaining lesson, return to root, English/light desktop, French/dark desktop and phone. All displayed images loaded and no overflow or browser errors. The final screenshot was inspected again after compacting controls and adding genuine group progress. Private evidence retained outside GitHub.

## Remaining

The next visual pass still needs the actual in-progress assessment screen and client-wide document register. Actual grant dates reflect current purchase/access authority; a separate fixed-clock delayed participant claim test is required before commercial release. No live deployment.

# L4c — Private learner notes (reference 11)

## Delivered

The My notes rail uses a compact variant of the shared rich-text editor: bold, italic, underlining, lists, links and safe plain-text markup. Notes are personal to the exact learner/grant/release/lesson; they are never present in staff reports or the library overview. The same note is available when changing course content language. Saving is explicit and returns the actual revision and timestamp. Stale edits are rejected, same-lesson access is checked under the grant lock, and an unsaved-navigation dialog preserves a learner's work unless they choose to discard. Empty notes may be cleared; suspended access cannot read or write them. The additive table has composite foreign keys and refuses a destructive rollback if notes exist.

## Verification

Full local Pest: 1,023 passed, 126 skipped, 23,266 assertions. PostgreSQL: 37 passed, 1,827 assertions, zero missing FK indexes. Focused learner test: 1/165, including ownership, locale, stale revisions, overlong requests without session flash, suspension and restoration, and clearing. TypeScript, PHPStan, Pint, formatting, lint and client/SSR builds passed. Actual synthetic browser proof saved bold text, persisted across reload and French content selection, cancelled and confirmed the discard modal, retained saved text and reviewed 12 EN/FR/theme/width views without overflow or page errors.

## Boundaries

No local-storage persistence, personal note sharing, export of learner notes, or fake save indicators. The timed caption track is separate. Private screenshots are not published. No real learner data, deployment or external provider calls.

# L9e — Active learner assessment navigator (reference 12)

## Scope

Use the actual in-progress attempt, whose assessment version and content language are frozen, as a compact question workbench. A learner moves between one question at a time rather than mounting every rich editor and evidence picker at once. The existing authoritative answers, save revision, timer, upload and submission behavior are preserved.

## Implementation

- Real question numbers and response counts come from the actual frozen question set and current form values. Choice, text, rich and file values remain in the same form across navigation; switching steps does not silently submit or discard them. The save draft action remains explicit; no unimplemented autosave or review flag is represented as active.
- A narrow right rail shows actual attempt number, content language, threshold and navigator. Compact selected choice cards, restrained focus and actual 44px coarse-pointer controls preserve keyboard access. The existing unsaved-leave dialog, timer and evidence rules remain authoritative. Step navigation pauses during upload and submission cannot race a draft save.
- The learner may submit through the normal route, with the original validated response set. An incomplete or stale attempt is still rejected by the server; no client-side invented grade or correct answer.

## Verification

Ran actual seeded PostgreSQL browser journeys twice with existing unused synthetic enrolments, then again using a fresh synthetic database for the exact final source. In each successful journey the learner started an assessment, selected a radio response, navigated to the rich question, entered a response, navigated back and forth, explicitly saved the draft, reloaded and checked both answers persisted, switched interface to French without changing frozen English content, used the phone/dark view, and submitted to the real awaiting-marking state. No page errors or horizontal overflow. All images loaded. Final private captures are actual browser evidence, not generated mockups. A separate non-authorised/unavailable fixture route returned a refusal; no backend permission workaround was made. Fresh PostgreSQL: 54 passed, 2,778 assertions, zero missing FK indexes. Full SQLite: 1,028 passed, 23,596 assertions, 138 skipped. TypeScript, SSR, Vite+, module isolation and PHPStan passed.

## Remaining

Return-for-revision policy, richer future gradebook, unified documents, operational and release gates remain separate. No actual payments, provider calls or deployment.

# Access · Readable resource operations

## What I did

Adapted the approved role matrix for domains with more than ten operations. Compact, labelled action cells wrap within each actual resource rather than compressing a global column grid. Small domains keep their existing grid. The role selector, filters, inspector, exact permission selection and review/save workflow are unchanged. Existing theme tokens and chiseled surfaces are retained. Contextual labels for buyer claims, release holds, confirmation and acceptance are localized.

## Checks

- Full local suite before final caption polish: 1,077 passed, 25,577 assertions, 140 skipped.
- Final TypeScript, SSR build and VP checks passed; 7,595 matching translation keys; module boundaries 0 references.
- Six actual Chromium views at 1440, 1180 and 390 pixels in English and French, light and dark. The tested content remained inside its container, with no horizontal page overflow.
- Selected the exact proposal acceptance permission and toggled a pipeline-read grant using a synthetic role, saved with a reason, then restored the original grant.

## Self-review

No backend permission semantics, workflows, dependencies or data migrations changed. The remaining obsolete permissions in other modules are deliberately not hidden; their conversion is separate.

## Data

Only synthetic browser fixtures participated in verification. No owner records were changed.

## Speed

The same rendered resource operations and existing draft state are reused, without extra network calls.

## Questions and gaps

Continue the resource-level conversion in Documents and other modules.

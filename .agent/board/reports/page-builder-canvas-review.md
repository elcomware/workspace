# Page Builder canvas review

## What I did

Replaced the surrogate section canvas with the real website renderer in page-only mode, preserving a separate full-site Live Preview. Native and custom sections share the actual site rendering and styles. Compact one-line outline, selected section controls, Focus section, responsive device/zoom, folding split panels and the existing keyboard resize grips support editing without duplicated chrome. Content, Design and Settings expose existing supported data; Page settings remain separate. The generic legacy page uses its saved renderer, explicitly marked saved-only.

## Checks

- Client and SSR build, TypeScript and complete frontend check passed: 1,242 formatted files and 521 linted files.
- Canvas bridge regression test: 10 passed, zero failed.
- Canonical translation check: 5,723 each for EN/FR; cross-module gate zero references; media doctor healthy.
- Actual seeded browser workflow verified native rendering/selection, focus, responsive sizing, zoom, both grips, collapse/reopen and full preview independent locale. The final custom workflow also verified authenticated saved-only generic mode, isolated unsaved draft, real media and document choice, save/reload, French save/publish, desktop and phone in French dark mode without viewport overflow or browser errors.
- Earlier browser runs stopped at overly exact locator strings; corrected locators verified actual field behavior in the final custom workflow.
- Local PHP dev dependencies unavailable; hosted CI checkpoint 6e83bd18 passed (run 51711548534). Final exact head hosted gate remains required.

## Screenshots

Actual seeded browser captures of custom Content, Design, Settings with Focus, French dark desktop and 390px phone accompany the review. Earlier native captures show the real home canvas and Focus.

## Self-review against the guide

The approved reference composition is preserved using existing application controls, shared tokens, connected tabs and real rendering rather than a fake screenshot. The preview frame omits public chrome in canvas mode. Full preview continues to render the public site. Real controls are bounded to existing supported fields; no invented schema capabilities.

## Data

Synthetic local SQLite and media only. No production data, deployment, workflow, lockfile or migrations changed. Unsaved editing remains in the trusted preview frame; direct public requests did not receive the draft.

## Speed

The actual document is rendered once per canvas frame, in-memory draft updates do not issue public draft writes. Preview is separate and on demand; no extra database model or table introduced. No production benchmark claimed.

## Questions and gaps

Legacy generic pages are saved-only because there is no arbitrary draft renderer for those routes; Focus is disabled with an explicit explanation. Hosted final check and integrated shared-tab verification remain necessary.

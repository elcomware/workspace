# T10 · Protect unsaved Document Studio drafts

## What I did

- In `Modules/Documents/resources/js/Pages/documents/index.tsx`, editing a draft now guards
  deliberate departure, including the global language switch and keyboard navigation. Cancel keeps
  the text; leaving requires explicit confirmation. Browser reload/close uses the native
  browser-managed warning. Background prefetch and in-Studio save/reload actions do not trigger a
  warning.
- Browser Back/Forward cannot be canceled. `Modules/Documents/resources/js/Components/draft-history.ts`
  keeps one in-memory snapshot for the current user, organisation and membership. Coming back checks
  fresh access and the record's current revision before exposing the text. A stale revision is not
  reopened. A new incoming handoff uses the existing replacement confirmation if a draft was
  retained. An interrupted first save carries its existing no-blind-retry state and attempt ID.
- `lang/en.json` and `lang/fr.json` add the three concise draft guard messages. No persisted
  document, template, letterhead, export, permission or save behavior is changed.

## Checks

| Check                      | Command                                                                                                             | Real final output line                                                                                                                                                                                                                                                                                                                                                                     |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| TypeScript                 | `npm run types:check`                                                                                               | `tsc --noEmit`; exit 0                                                                                                                                                                                                                                                                                                                                                                     |
| Scoped formatting and lint | `node_modules/.bin/vp check Modules/Documents/resources/js/{Components/draft-history.ts,Pages/documents/index.tsx}` | `pass: Found no warnings or lint errors in 2 files`                                                                                                                                                                                                                                                                                                                                        |
| Whitespace                 | `git diff --check -- <changed files>`                                                                               | Exit 0                                                                                                                                                                                                                                                                                                                                                                                     |
| Actual Chrome + PostgreSQL | `bash workspace-resume-evidence/run-document-draft-guard-qa.sh` using immutable `documents-R_lL68kH.js`             | Locale switch and keyboard navigation Cancel kept exact text; hover was silent; native reload Cancel kept the draft; explicit discard switched to English; Back→Forward resumed exact text after one fresh validation request with no browser-stored draft text. A separate actual server save advanced to revision 2; stale version 1 text did not reappear. Zero browser errors, exit 0. |

## Screenshots

`workspace-resume-evidence/document-draft-guard-verify/document-fresh-version-fr-1440.png` shows
the true revision 2 in Document Studio after a stale history restore was refused. Inspected in
Chromium. Browser-managed confirmation is captured as a real dialog event with exact French copy,
rather than a screenshot of synthetic app chrome.

## Self-review against the guide

The browser warning is native, not a new custom modal pattern. The new loading/refusal copy
makes the fresh access check explicit. An old bookmarked history entry does not grant access
to private unsaved text. Nothing is automatically saved or sent.

## Data

No migrations or seeder edits. Tested using a fresh disposable PostgreSQL database with synthetic
documents; no owner data used. One snapshot lives only in a running tab's JavaScript. Its text
is never written to browser storage or history. Explicit discard, scope changes and successful
restore clear the buffer.

## Speed

No new query on normal editing or navigation. Only a true Back/Forward resume with a pending
snapshot requests fresh membership/access and the existing record list once before disclosure.

## Questions and gaps

Chromium verified; browser-managed reload/close warnings vary by browser. The in-memory buffer
does not survive a hard refresh or tab close after choosing to leave. This verification does not
claim full cross-browser history coverage or a live permission-revocation stress test.

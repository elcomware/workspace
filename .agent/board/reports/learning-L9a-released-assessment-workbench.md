# L9a — Released assessment workbench (reference 20)

## Scope

A real released learner assessment now shows the learner's own submitted responses, the actual released rubric and feedback, and a recorded event timeline. The running layout follows the approved two-column reference rather than a single score card. The screen remains read-only for released results; another attempt uses the existing authorised start action, not a fabricated return-for-revision or resubmission control.

## Implementation

- A narrow projection of the current verified learner's own released attempt uses the frozen assessment language. It returns only selected choice labels, the learner's actual text and selected evidence file, real criterion weights and scores, and existing start, submission, release and correction timestamps. It never serializes the answer key, unpublished grades, correction reason or staff-only data.
- Actual correction marks supersede earlier released marks. Missing scores remain unknown. The existing verified resource download is used for the submitted file; approved RichText rendering is used for rich answers.
- Shared panels form a compact two-column desk with the summary and submission on the left and reviewer feedback, rubric and timeline on the right. Icon badges, chiseled surfaces, compact facts, localized strings and thin progress markers remain legible in light/dark. Narrow screens stack in logical reading order.

## Verification

The focused PostgreSQL test initially failed because the released projection did not exist (230 assertions); corrected test passes 476 assertions including frozen French response, actual current rubric, withheld unpublished review and no answer key/moderation reason. Fresh complete PostgreSQL: 54 passed, 2,680 assertions, zero missing foreign-key indexes. Full SQLite: 1,028 passed, 23,498 assertions, 138 skipped. PHPStan zero, Pint, Vite+, TypeScript, SSR and module-isolation checks passed.

Four genuine running-app screenshots at 1586×992 and 390×844, English/light and French/dark, were compared with the approved reference in private. The browser asserted actual loaded images, submission, rubric, three recorded dates, no overflow and no page errors. The reference is not a literal data fixture: the actual released assessment has no returned-for-revision event or editable resubmission. No invented chronology, evaluator identity or marks. Private screenshots remain outside GitHub.

## Remaining

Dedicated optional return-for-revision workflow needs separate assessment policy and tests before representing such a state. Remaining raster comparisons, operational policy and release gates are not closed by this improvement.

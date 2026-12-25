# L5c2 — Marking, release and correction workbench

## Result

Reference 08: actual compact queue, selected learner and response, private file evidence, and separate scoring/feedback inspector. Learner initials represent actual record identity (no fictional portrait). Submitted date, offering and state are real. Search, offering, assessment type, locale and status filter the entire authorized paged queue; option projection is bounded to 100 distinct offerings and locales from the same tenant/facilitator scope. Existing permission checks remain in force. No export or board control is added without corresponding functionality.

Marking uses actual frozen criterion percentages, not fake points. Clearing a score removes the criterion value, so blank is not zero. Zero remains a valid explicit value. The existing required rubric gate, manager release, confirmation dialog and immutable correction history remain. The draft-navigation guard prevents accidental loss. Feedback is currently the existing plain text contract; no false rich-text capability. This is a substantive reference-08 match, with distinct intentional deviations in rubric format, source attachments, imagery and feedback markup.

## Verification

- Focused new test initially failed because unfiltered queue returned two rows instead of one; passed after scoped filters. Facilitator foreign-offering filter returns empty and exposes only assigned offering option. Full SQLite 1,026 tests passed, 23,436 assertions, 126 skipped; fresh PostgreSQL 40 passed, 1,997 assertions, index audit zero. Pint/PHPStan/TS/VP/build SSR/xmod/translation catalogue consistency.
- Actual synthetic second attempt: learner submitted; staff filtered pending queue, entered explicit zero then cleared it (invalid empty input), marked 80% criterion, finalized and independently released, learner saw 90%. Staff reviewed and released correction to 60% criterion with reason, learner saw 80%, immutable history remained. Final style checked in real correction view and twelve English/French light/dark 1440/1180/390 browser views without overflow/page errors. No real course or personal data.
- Private evidence: local screenshot folder learning-L5c2-marking. No private mockups/images pushed, no deployment or live payments.

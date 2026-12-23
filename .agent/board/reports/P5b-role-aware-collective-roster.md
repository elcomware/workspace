# P5b — Role-aware and collective questionnaire roster

## Delivered

- A separate version-pinned confirmation snapshot on the existing actor-owned proposal, without changing legacy roster fields or routes.
- Only roles in the published definition are required. A collective self reviewer is an explicitly selected current group representative, never a dummy employee; team/unit leads are proposed and overrides require a reason.
- Individual and collective targets can coexist in one frozen confirmation and cycle. Separate confirmations may use separate templates, but duplicate subject/cycle is rejected. Anchor date determines subject cohort; current staff, leadership and account facts determine reviewer eligibility. No implied historical leadership.
- Confirm and launch share the confirmer lock and cycle lock; fresh preview and exact seat identity are checked again before launch. Submit rechecks current employment just before insert. Content stays private; audit records IDs/counts only.

## Verification

- TDD: initial missing reviewer-seat and preview classes; collective self representative rejected before implementation; submit eligibility regression initially accepted after staff revocation.
- Actual SQLite: 11 tests, 156 assertions. Disposable PostgreSQL 17: 11 tests, 156 assertions. Includes legacy roster and answer tests, one-person self questionnaire plus distinct company review, manager-only team collective, stale lead/explicit override, duplicate retry, final staff recheck.
- Whole repository PHPStan: zero errors. Pint on touched files passed.
- Hosted exact CI and independent review are the merge gate.

## Remaining

No new HTTP/UI exposure in this slice. Manager launch and assessor workbench, role reassignment audit/history, full cross-role browser walkthrough, scoring and moderation follow. Separate current-representative and privacy tests before public workbench activation. Existing review records are unchanged.

# L9h — Course registration review

## Scope

The client course-registration entry and confirmation use real course and participant facts, not a mock checkout. Existing request, capacity hold, named-participant claim and paid purchase authority remain unchanged.

## Implementation

- Share the exact capacity computation used by paid-seat allocation. Advisory remaining seats account for approved enrolments, unexpired held seats and paid seats; actual allocation still rechecks under its authoritative transaction. A missing limit is not zero. Display real course dates, language and lesson count.
- One shared chiseled review modal with compact three-stage progression, actual signed-in verified participant, free request confirmation and paid quote review. The paid participant selection distinguishes self from another learner. A named learner is not represented as identity-verified, and access remains dependent on verified payment and claim.
- Review uses exact quote net, tax, total, scope, terms/version and expiry. Consent is required before the existing purchase endpoint; the disabled sandbox checkout remains disabled. Free registrations have no fabricated terms or charge. Existing hold and claim tabs still work through their respective backend routes.
- Preserve private course-cover scope: no newly public access to a learner-only asset. Use the existing learning artwork fallback where no approved registration cover exists.

## Verification

Initial HTTP test red for missing course and verified participant facts; implemented 1/39 actual registration assertions. PostgreSQL full regression 62 tests, 3,448 assertions, zero missing foreign-key indexes, including the actual accepted-order/seat hold check and advisory remaining-seat change. Full SQLite 1,029 passed, 23,708 assertions, 138 skipped. PHPStan zero errors, TypeScript, SSR, format/lint and module boundaries passed.

Actual browser used a new synthetic verified user and a real free offering in the isolated seeded database. Opened review, checked identity, course facts and dark backdrop, cancelled once, verified French desktop/dark phone, then confirmed the request. Persisted registration requested with zero grants before staff approval; one client shell and no browser errors or overflow. After visual inspection, widened the modal to the approved reference's proportion and shortened the availability caption with a help tip; rebuilt and reran. Actual free flow screenshot differs deliberately from paid review because no payment is due. Paid quote/consent/settlement have integrated synthetic HTTP/worker acceptance; paid-provider browser checkout cannot be represented as verified until sanctioned sandbox onboarding. No live charges or external notifications.

## Remaining

Actual sandbox onboarding, complete registration image approval and full package raster acceptance remain separate. No new public access to restricted media.

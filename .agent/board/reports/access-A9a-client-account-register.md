# Access A9a — unified client account register

## Scope and decisions

- Access now contains an independently permissioned Client accounts register, separate from Team accounts and staff invitations. One verified or historical identity can have project, purchase and learning relationships; records are deduplicated by identity, source and record. Counts describe associations, not current access or payment.
- Portal owns project and fixed/digital order associations; Learning contributes registration and consumed training-order associations through the tagged core record-source contract. No arbitrary client identity lookup, private payment evidence, grade, answers, entitlement token, private links or staff role information are projected.
- Tenant-scoped count, filter, search, paging and selected identity use a fixed query count. New canonical `access.client_accounts.view` maps only existing concrete full access administrators; project/people managers are not automatically widened. Navigation derives from the separate permission and actual route.
- The Access register stylesheet is shared in the design system instead of duplicating it across Access and Portal. The client register uses the same compact summary cards, selectable rows, right inspector and contextual HelpTip, with source badges and French/mobile support.

## Verification

- Exact SQLite regression: 1,064 passed, 24,875 assertions, 140 skipped (1,204 total).
- PostgreSQL: five tests, 699 assertions, including three real synthetic purchase flows. The file buyer had actual project, purchase and learning relationships simultaneously; the registry showed one identity with all three distinct counts even after a product dispute. No sensitive results or payment details.
- Real project registry test compares one versus 23 distinct clients: at most four queries with identical count, 20 rows paginated. Separate reader permission and foreign/nonmember denials verified.
- PHPStan zero errors; Pint, TypeScript, final client and SSR build; Vite+ 1,576 formatted/622 linted, 7,415 matching EN/FR keys, module and token checks, nine staff navigation tests; zero missing foreign-key indexes.
- Actual synthetic Chromium EN desktop showed a mixed project/learning client and separate learner, used the project and learning filters and selected the record; staff-only reader was denied. French dark 390px mobile displayed readable badges and counts, no horizontal overflow or browser errors. Screenshots reviewed. Real purchases were verified using the PostgreSQL integration rather than invented UI values.

## Remaining

This is the client identity register, not entitlement administration. Separate project/purchase/learning detail and actions, client invitations, independent account security/revocation, multiple staff assignment invitations, remaining route families and full migration/source audit remain. No production data, provider calls, email or deployment.

# T12 · One main navigation, contextual workspace controls

## What I did

- Recorded the owner's 22 December rule in `.agent/05-screen-patterns.md`: main shell links own peer destinations once. Inner workspace controls belong to the selected workspace or record.
- Direction's Business units destination is now independent of Strategy's plan shell. Removed its duplicate inner link and irrelevant plan buttons on the units screen. Kept the actual unit tree, scorecards, Manage units action and linked objectives/indicators. A unit's linked strategy record performs real navigation with its plan and record in the URL.
- Removed the duplicate Directory and generic Payroll/My payslips buttons from People’s header. People & hiring is the canonical global directory destination. Genuine People subviews (organisation, hiring, open roles, onboarding and leave) and record-level actions still work; payroll remains in the main People group.
- Read-only audit of the current routes and nested components from Direction to Settings found that project tabs, record links, CMS editor modes and Settings' own permission/organisation sections are contextual, not duplicates. Do not remove those actions.

## Checks

Whole repository after source changes:

| Check            | Result                                           |
| ---------------- | ------------------------------------------------ |
| Pest parallel    | 263 passed, 3,113 assertions, 1 skipped          |
| TypeScript       | Exit 0                                           |
| PHPStan          | 0 errors                                         |
| Pint             | Passed                                           |
| npm check        | 525 formatted, 367 linted, no warnings or errors |
| Module isolation | 0 refs                                           |
| Tokens           | TOTAL {} dry run                                 |
| Client and SSR   | Production builds completed                      |

Real app: PHP 8.4, disposable PostgreSQL, migrated and seeded. Before the change the Business units inner rail, People Directory tab and Payroll button each duplicated a main destination. After the change there were zero of those controls. On 1440 and 390, Business units had no plan-only navigation; its selected unit and linked objective worked, including `open=16&plan=2&section=okrs`. Strategy still had its contextual plan navigation (map and objectives verified). People leave and returning through the main People & hiring link worked. A regular seeded staff member did not gain Hiring access and opened payroll from the main menu. French dark and phone views checked for the affected screens, with no page-level overflow on tested phone flows.

## Screenshots

Private verification evidence includes before/after Business units and People at desktop, French dark Business units, and 390 French People.

## Self-review against the guide

Reused existing panels, SplitPane and contextual workspace controls; no new controls, permissions or business rules. Main peer links now own these specific destinations. The existing English body text of Strategy/People is a separate localization gap, not marked translated by the French shell check.

## Data

No database or migration changes. Tests used disposable seeded data only.

## Speed

No new queries, indexes, cache or queue changes. T14 remains separate.

## Questions and gaps

This removes confirmed duplicates; other existing genuine workspace subviews remain. The next round must audit actual destinations and click depth across all remaining workspaces. In particular, the People subviews still require entry into People & hiring before choosing a local view; promoting common subviews without exposing role-restricted Hiring requires a precise permission-aware navigation plan. This is not the complete production rollout. Finance has its own separately verified branch/PR.

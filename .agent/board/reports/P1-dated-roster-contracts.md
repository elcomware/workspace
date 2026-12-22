# P1 · Dated review roster contracts

## Scope

Expose only the People and Access facts needed by a forthcoming scoped reviewer preview. Existing StaffDirectory and organization navigation contracts are unchanged.

## Implementation

- People: include employees from their hire date through their final employment date, even without accounts or effective contracts. Resolve the stable unit ID of the latest effective employment contract, including contract end date; break equal start dates by ID. Current manager is a recorded fact only, never invented for historical or future dates.
- Access: return current unit hierarchy and team identities, effective dated distinct team assignments, and current active workspace-member IDs. Do not claim historical hierarchy or lead data where none is stored. Current leads are omitted when the account is inactive.
- Typed readonly DTOs and null implementations; all data scoped by organization. Membership assigned to a subject is not proof of current access. The future Performance service must independently verify current reviewer eligibility.

## Verification

- Red: both contracts did not exist. Green: SQLite and isolated PostgreSQL 17, 3 tests and 30 assertions across both contracts: effective contract transitions, future hire, departure boundary, no-account subject, no-contract subject, other tenant, current vs historical managers/leads, duplicate overlapping team membership, suspended lead, empty team, expired and future team membership.
- At 25 and 500 employees with a current employment contract the People roster fetch uses exactly one SQL call and resolves each unit, in both databases. This does not certify the complete endpoint budget or latency.
- PHPStan zero errors after explicitly realizing a list; scoped Pint passes. Hosted full checks and independent review required.

## Remaining

No route or UI is added yet. Integrate the two contracts with scope validation, eligible reviewer mapping, explicit missing assignments and overrides, audit, preview controls and browser acceptance. Historical hierarchy/lead uncertainty requires explicit human confirmation.

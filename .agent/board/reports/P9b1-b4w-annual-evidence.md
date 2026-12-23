# P9b1 — Annual B4W rule versions and evidence preview

## Delivered

One explicitly selected organization/strategic/annual-plan anchor, immutable rule versions and exact normalized metric bindings. Every indicator can earn credit once. Reads use dated authoritative P4 period evidence, not cached values, with bounded bulk queries. Missing or incompatible evidence stays unknown; a legacy reporting window crossing the annual boundary affects only its own indicator. No private check-in narrative is returned. Rules and targets belong to their version, not global defaults.

## Verification

- Recovered all five tested source files byte for byte and verified checksums before integration. Root actual SQLite 6 tests, 52 assertions (including pure scorer); PostgreSQL 17 annual evidence feature 1 test, 28 assertions. Builder also ran the pure scorer alongside the PostgreSQL feature for 6 tests, 52 assertions.
- Tests distinguish authoritative key-result reading from cached value, versioned target recalculation, wrong tenant and role, duplicate binding, incompatible units and legacy crossing, unchanged query count from 3 to 30 indicators.
- Whole PHPStan zero and touched Pint passed; independent review approved the correction. Exact hosted checks remain required.

## Remaining

This is a current evidence preview for one annual anchor aligned to the existing calendar-year registry, not fiscal calendar equivalence or final historical publication. Exact numeric source provenance, immutable reviewed publication and correction chain, multi-anchor company rollup, accountable movement and UI are planned separately. No invented target, dividend calculation, HR grade, live financial data, or external delivery.

# T04/T05 · Cash overview and banking as-at integrity

Before formal financial statements, existing cash and banking screens must honor the selected as-at date. Previously the monthly cash series included posted future entries later in the selected month, and the banking list ignored the selected date even while the account balances respected it.

The cash series now groups the same existing posted account movements and preserves prior-month buckets, but ends at the day after the selected date (exclusive). Banking transactions apply the same inclusive booked-on cutoff before ordering and limiting the entity-scoped result. No tax, accounting classification, currency conversion, reconciliation or legal rules are changed. This series remains gross cash-account movement, not a statutory cash-flow statement.

## Verified

Synthetic posted ledger entries and actual bank transaction rows on 12, 15, 16 and 28 February demonstrate the red case (before change, 15 February incorrectly reports 1,150 in and 750 out instead of 250 in and 50 out). On 15 February, the corrected cash movements and bank references exclude both later dates; exact decimal account balance is 1,200. On 28 February the full movements and balance of 1,400 return. Prior month remains 1,000. Existing entity isolation regressions run in the same suite.

Isolated Finance suite 38 passed, 330 assertions. Scoped PHPStan zero errors and Pint passed. No user data or real financial transactions.

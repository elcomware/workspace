## What I did

Prepared an unpublished backend foundation for explicitly applying reviewed tax to one saved invoice line. It is not a release of reviewed-tax billing: no route or UI calls the new service, and the enable switch defaults off. No issuance, receipt, ledger, or client-invoice consumer changed.

- Uses the legal entity's resolved accounting window. The exact newest reviewed policy, approved fingerprint, active activation and fiscal bounds must cover the selected issue date. No backdating from due date, stale source, inactive entity, mixed currency, existing line tax, or previous policy fallback.
- Confirms an exact draft revision (including line identity/inputs and prior application), so a changed or replaced line or concurrent apply invalidates a stale request. Tax evidence is append-only per selected invoice and line while existing saved invoice amounts remain unchanged.
- Preserves the exact rate, explicit treatment, per-line amount and rounding, source evidence and fiscal year in an auditable history. Neither raw source evidence nor the protected approval fingerprint is passed in the service's display projection.
- A later edit, date/calendar change, or revocation makes the old selection unusable without rewriting the historic snapshot.

## Checks

| Check                             | Actual output                                                  |
| --------------------------------- | -------------------------------------------------------------- |
| PostgreSQL 17 disposable database | 14 passed, 608 assertions; missing foreign-key indexes: 0.     |
| In-memory SQLite                  | 7 passed, 332 assertions; 4 intentional PostgreSQL-only skips. |
| Scoped Pint and PHPStan           | Pass, 0 static analysis errors.                                |
| Report format and whitespace      | Passed.                                                        |

The synthetic test keeps a reviewed `117.2600` total from a July-year application, checks the stale draft revision after editing, and proves calendar drift, revocation and archiving reject new applications. It checks the invoice remains a draft with its original line rate and leaves reviewed estimate history, journal and payment tables untouched. Existing legacy estimate and invoice tests remain passing. The test invokes the unpublished service directly; there is no application endpoint to exercise.

## Screenshots

Not applicable: nothing exposed to the user yet.

## Self-review against the guide

One additive migration, the unpublished default-off configuration and two Finance services. No discovery, route, external contact, host access or owner records. The legal-entity, membership and draft locks are used for the isolated application writes. No official status, reference, receivable, payment, portal or journal mutation was added.

## Data

The only new persistent data is history created by the gated service, exercised with fictional inputs in an isolated test database. No seeded rates or actual legal conclusions.

## Speed

Scoped account and application lookups use indexed tenant and invoice keys. No network calls, background processing or bulk recomputation.

## Questions and gaps

Keep the apply control unpublished until exact issuance and settlement share the same frozen record. Legacy issuance must not silently use a zero-tax line once reviewed tax is selected. Existing float/rederived totals in billing views, portal, payments, and receivables must consume the frozen issued values before release. Posting, filing, purchases and prior issued invoices are separate.

## T06d2 integration map (read-only plan)

| Area                                            | Exact files and required change                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Issue, dates and numbers                        | `Modules/Finance/app/Actions/IssueInvoices.php`: resolve under the existing sorted entity/draft locks; distinguish legacy and reviewed intent; validate current date, fiscal window, current authorized application and exact draft/line revision before allocating any number; freeze the per-line reviewed amounts and provenance in the same transaction as status/number. The legacy path currently sets `issued_on=min(today,due)`; reviewed lines must not take that backdating fallback. Use a dedicated immutable issue snapshot protected by scoped keys, without loading current policy for already-issued readers.                                                                                              |
| Draft and receipt input                         | `Modules/Finance/app/Http/Controllers/FinanceController.php`, `Actions/SaveInvoiceDraft.php`, and Finance `resources/js/Components/finance/{InvoicesSection.tsx,types.ts,invoice-utils.ts}`: current input is JS/PHP float and the edit form can reuse gross as its input. Reviewed drafts need a separate exact decimal base and confirmation of the intended issue date; future receipt entry must use an exact validated decimal string and not a UI-computed float balance. Keep the existing legacy input behavior separate.                                                                                                                                                                                          |
| Finance totals and exact settlement             | `Modules/Finance/app/Services/BillingBook.php` currently sums floats and rounds invoice/tax values to 2; `Actions/AllocatePayment.php` recomputes floats and allows 0.0001 epsilon; `Actions/RecordInvoicePayment.php` float-rounds receipt input/allocations and then updates status. Reviewed invoices must use the frozen gross and decimal subtraction/sum, reject a 0.0001 overpayment, and settle only at exact zero. Include exact receipts and remaining balance from one server routine; do not gate legacy historical reads on a current activation.                                                                                                                                                             |
| SQL consumers                                   | `Modules/Finance/app/Services/OverviewData.php` and `Services/Contracts/FinanceReceivables.php` currently calculate quantity × rate and convert some priority labels through floats (receivables priority includes drafts as review tasks). Join/use the frozen exact amount for reviewed issued records, preserve legacy expressions separately and never include applied draft tax in posted or outstanding balances.                                                                                                                                                                                                                                                                                                    |
| Cross-module billing, presentation and currency | `Modules/Finance/app/Services/Contracts/FinanceBillingLedger.php` and `app/Contracts/Finance/BillingMovement.php` currently pass a float and no currency to `Modules/Reporting/app/Services/PortfolioOverview.php` and `Modules/Integrations/app/Services/EcosystemData.php`, which sum floats; `Modules/Reporting/app/Services/ReportSourceRegistry.php` only counts movements. Extend the contract compatibly with exact amount/currency where reviewed movements are exposed; do not sum incompatible currencies. Separately keep `BillingBook::postings()` distinct from true posted-journal reports, which should stay unaffected until explicit posting work.                                                        |
| Client invoice and printable receipt            | `Modules/Finance/app/Services/Contracts/IssuedClientInvoices.php` and `app/Contracts/Finance/ClientInvoice.php` currently expose float total/balance/receipt amounts and a rate-only line via `Modules/Portal/app/Services/PortalProjectData.php`. Portal `resources/js/Components/{billingDocument.ts,project/InvoicePreview.tsx,overview/ProjectOverview.tsx}` currently multiplies JS Number quantity/price/rate or subtracts displayed floats (and overview uses a zero-falsy balance fallback). Preserve compatibility but use frozen exact string totals/line and receipt values on reviewed records; process locale display without generating new monetary values. Never expose approval source/actors to clients. |

### Verification before release

- New actual PostgreSQL issue/settlement regression: an explicitly applied half-even fixture such as gross `117.2600` appears unchanged in draft, issue, finance detail, overdue, receivable, client view and receipt. Record an exact partial then final receipt; 0.0001 excess fails without changing status, allocation, sequence or receipt. Assert no new journal/tax posting.
- Batch issue is atomic: a stale/revoked/archived/wrong-currency/newer-version member rejects the entire batch before sequence increments. Recheck after lock and test calendar boundary, changed due date, and one concurrent edit or revoke. Compare legacy issue and receipt reconstruction against fixture outputs before/after.
- Frozen issued read regression: change policy, activation, calendar and display locale after issue; no change to historical values, invoice number or balance. Verify report/currency isolation in `ReportCurrencyIntegrityTest.php`; re-run `DraftInvoiceTaxEstimateTest.php`, `ReviewedDraftInvoiceTaxEstimateTest.php` and `tests/Feature/Workspace/Finance/FinanceAndOperationsTest.php` for nonreviewed behavior.
- Extend `Modules/Portal/tests/Feature/PortalSupportTest.php` and add an actual Chromium tenant/client preview and document/print proof in two locales. Assert frozen line tax/gross, exact zero balance and no private review data. No claimant data or real charges.

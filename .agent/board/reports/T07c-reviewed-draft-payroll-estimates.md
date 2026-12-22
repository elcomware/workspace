## What I did

Added separate protected approvals for employer assignments and exact activation for both payroll parameters and employer assignments. An organization Access manager other than the author or requester activates each reviewed version for an explicit period. Payroll managers can record an exact internal estimate from both activated versions and read saved results by contract, entity and fiscal year.

- The production-capable workflow is available by default on PostgreSQL, but has no usable default rates, assignment or activation. An emergency stop blocks new activations and calculations without hiding history or disabling revocation.
- Employer review binds the exact assignment and a digest of the source to the protected approval. The approval contains no employee name, raw employer citation, pay or position. An employer approval never appears as a parameter approval link in Access.
- The protected employer review also binds the exact persisted contract base and frequency with a versioned, scoped HMAC derived from the stable application key. The commitment is server-only and is not shown in the reviewed snapshot or Access. Missing/invalid key or contract drift denies new estimates and activation. Pre-commitment approvals and approvals made under a previous application key require a new employer assertion and independent review; saved estimates remain readable.
- Employment selection is contract-wide before checking the selected entity. A newer transfer, pending or expired rule, or revocation cannot cause a fallback. Both today's date and the assessment date must qualify independently of the request’s date. No new calculation can be backdated past a revocation or before activation.
- The shared legal-entity fiscal rule is the existing Finance calendar algorithm, now called through one common helper. Activations cannot span two fiscal years. The contracted period and currency must also match. Saved results retain the original fiscal boundaries even when the current calendar changes.
- Exact calculation uses the persisted decimal base, configured fixed amount or percentage, and the explicitly reviewed rounding method. The saved result includes configured amount, frequency, version fingerprints and exact money. It does not change the contract, create a pay run, issue a payslip or voucher, or post to the ledger.
- Archived entities cannot record new estimate setup, approve activation inputs, activate or calculate. Authorized historical reads and revocation remain available.

## Checks

| Check                                                                                  | Actual output                                                                                                            |
| -------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Test-first employer approval and reviewed estimate routes                              | Both returned 405 before the endpoints existed. Base-pay drift before activation originally returned 201 instead of 422. |
| Dedicated PostgreSQL 17 with Payroll, existing protected links and Finance regressions | 12 passed, 586 assertions.                                                                                               |
| In-memory SQLite, same scoped suite                                                    | 9 passed, 373 assertions, 3 intentional PostgreSQL-only skips.                                                           |
| SQL index audit                                                                        | Missing foreign-key indexes: 0.                                                                                          |
| Two application processes on synthetic PostgreSQL                                      | Second-entity employer writer blocked on the exact contract row with 55P03, then succeeded after release.                |
| Scoped Pint, PHPStan and whitespace checks                                             | All passed; zero static analysis errors.                                                                                 |

The PostgreSQL test retained `9999999999999987.9988` as stored base and calculated `1234559999999998.5184` under a fictional test parameter. HTTP checks include independent reviews and activator, July fiscal expiry, changed calendar without refiling history, transfer to another entity, revocation with emergency stop active, archived entity scope, and unchanged payable and ledger records.

## Screenshots

Not applicable: this slice adds backend endpoints only.

## Self-review against the guide

All endpoints inherit verified tenant membership and use the applicable organization-level permission. New write paths take the entity lock, current verified membership and the contract lock where applicable. The contract lock also covers the existing employer assignment writer. Successful JSON responses are private and no-store; audit logs contain identifiers, not salaries or source evidence. No shared UI, dependencies, production records, real rates, or deployment work.

## Data

Additive migrations introduce employer review, distinct activation and revocation tables for each kind, and immutable estimate history. Existing employer and parameter configurations remain intact. No actual rates are bundled.

## Speed

Parameter and employer selection reuse the existing effective-date indexes. History is indexed, optionally filtered by frozen fiscal year and cursor-paginated per scoped contract. No network calls.

## Questions and gaps

The next UI slice needs scoped employer/contract discovery and the Review, Activate, Revoke and History screens. The generic Access desk must not open an employer approval as a parameter review. This work does not establish statutory compliance or change official payroll computation or posting. The full hosted whole-repository gate was not run in this lane.

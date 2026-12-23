# M2 — retained client project history

## What I did

Prevent reassignment of a project with retained client-facing history to a different account. Project updates use a fresh scoped locked row; typed Portal/Support contracts deny unsafe changes when the source is unavailable. Delivery checks its own retained records. Projects without external history remain eligible. Existing financial records, historical grants and messages are not deleted or rewritten. The localized validation explains that a new project is required.

## Checks

Exact source `29d5101422795ff9fbdcb7dd6ad654cca76568d1`; [hosted CI 51342076642](https://github.com/elcomware/workspace/actions/runs/51342076642): `completed / success`. Job ci reports success for SSR build, npm check, TypeScript, PHPStan, Pint, module boundaries, design tokens, parallel Pest and fresh PostgreSQL installation with seeders.

| Check                                | Command                                        | Real final output                                            |
| ------------------------------------ | ---------------------------------------------- | ------------------------------------------------------------ |
| Isolated focused SQLite              | Pest delivery, portal and setup suites         | `10 passed; 843 assertions`                                  |
| Isolated focused PG17                | same suites in disposable PG                   | `10 passed; 843 assertions`                                  |
| Integrated focused SQLite and PG     | project transfer/scope regression              | `4 passed; 317 assertions` each                              |
| Integrated full local                | Pest parallel (related draft overlay included) | `798 tests, 774 passed, 24 expected skips, 17973 assertions` |
| Static                               | scoped PHPStan / Pint / xmod                   | `0 errors`; `passed`; `0 refs`                               |
| Hosted full repository               | CI job above                                   | `success`                                                    |
| Media doctor or owner data migration | Not run against owner environment              | Not claimed                                                  |

## Screenshots

No new UI screen; shared localized existing project validation. Previous isolated client workflow evidence is not a separate test of this transfer guard.

## Self-review against the guide

No new UI component, data model, settings or colour. Existing validation pattern and EN/FR dictionaries; independent sequential-scope review passed.

## Data

No migrations or seed changes. Only synthetic isolated test data; no owner's development or production database changed.

## Speed

No new index or queue; small bounded existence checks on an account change only, using owned relations and module contracts; no new page queries. No performance claim at production scale.

## Questions and gaps

This is sequential retained-history protection, not a blanket concurrency proof. Other first-history writers and retrospective imported histories require separate validation. Actual staging host is not certified.

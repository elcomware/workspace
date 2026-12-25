# C6 · Staff configuration of reviewed provider clearing

## What I did

- Added the attached **Provider clearing** tab within Bank and cash. Its register is a scoped cursor-paged view of immutable policy versions, with the existing chiseled shared modal, date fields and bounded remote comboboxes. No duplicates in sidebar. A dedicated view does not load unrelated banking balances or implicitly provision a chart.
- Added an internal `CheckoutConfigurationIdentity` contract whose selected configured provider, merchant, mode and currency are available before transport activation. It reads only non-operational identity metadata, not credentials, URLs, capabilities or sessions. Staff projections mask merchant identifiers; a keyed context fingerprint detects stale form context. Submission re-resolves the context and seller under the canonical transaction locks.
- `ProviderClearingRegister`, `ProviderClearingEvidence::choices`, `ProviderClearingController` and the optional bounded `Approvals::configurationReviewers` lookup show existing eligible detailed ledger accounts only, exact existing receivable account, and eligible independent named reviewers. The canonical `ProviderClearingPolicyVersions` service retains all authoritative ledger/permission/version/overlap/binding checks. No invented account codes or new accounts.
- Protected named reviewer opens the exact pending snapshot and may approve or reject it. Revocation is explicit and retains the historical accounting classification. All staff reads are tenant-scoped, no-store; raw merchant identity, credential values and approval binding never appear in the broad register. Binding is exposed only for authorized named review. No transport enablement, provider call, payment, receipt or journal posting.
- Canonical EN/FR keys; generated translations regenerated from source. Current main contributions preserved; no workflows or lockfiles changed.

## Checks

| Check                           | Command                                                                                                                 | Real output                                                                           |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| Checkpoint whole hosted CI      | [run 51737375836](https://github.com/elcomware/workspace/actions/runs/51737375836), head `d08a2e5`                      | 942 passed (21157 assertions), 55 skipped; every step successful                      |
| PostgreSQL focused policy tests | `vendor/bin/pest Modules/Finance/tests/Feature/ProviderClearingPoliciesTest.php --compact` (new isolated PG17 database) | 4 passed, 92 assertions, 0 failed                                                     |
| SQLite focused policy tests     | same, isolated in-memory DB                                                                                             | 3 passed, 76 assertions, 1 PostgreSQL-only skipped                                    |
| PHPStan focused                 | `vendor/bin/phpstan analyse --memory-limit=2G --debug` (changed service/controller/test files)                          | `{"tool":"phpstan","result":"passed","errors":0}`                                     |
| Pint                            | scoped `vendor/bin/pint ...`                                                                                            | `{"tool":"pint","result":"passed"}`                                                   |
| Frontend                        | `npm run check`                                                                                                         | 1333 files correctly formatted, no warnings or lint errors in 556 files on checkpoint |
| Build/types                     | `npm run build:ssr` / `npm run types:check`                                                                             | exit 0 after bounded-concurrency retry                                                |
| Module boundary                 | `php scripts/agent/xmod.php`                                                                                            | `0 refs`                                                                              |
| Tokens                          | `python3 scripts/agent/tokenize.py`                                                                                     | `TOTAL {} dry run`                                                                    |
| Translation compilation         | `php scripts/agent/build-translation-catalogues.php --check`                                                            | consistent EN/FR, 6137 keys on checkpoint                                             |
| Fresh scratch PG schema         | guarded DB `elcomware_freshcheck`, zero tables before `artisan migrate --force`                                         | all migrations completed; `Missing foreign-key indexes: 0`                            |
| Media/fresh seed                | checkpoint hosted CI PostgreSQL fresh install                                                                           | success                                                                               |

First endpoint test failed with expected 404 before implementation. Checkpoint CI initially found three PHPStan magic-property issues in test assertions; converted to typed PHPUnit string assertions, no ignores; exact rerun passed. First local build/browser renderer killed by shared-machine resource pressure; bounded build concurrency and short independent browser processes succeeded. Integrated latest main `5841530e` (only canonical finance dictionaries overlap, no conflicting entries), regenerated 6175 EN/FR keys, whole Pint pass, module refs 0, CSS tokens `TOTAL {} dry run`, whole `npm run check` 1349 formatted / 559 linted clean with report, client and SSR build and types exit 0, focused SQLite 3 passed / 76 assertions / 1 skipped, and **whole PHPStan zero errors**. Final exact hosted CI is required; checkpoint result is not a claim about final head.

## Screenshots

`storage/agent-review/clearing-policy/index.html`, 75 original Chromium screenshots, shared separately. 72 matrix images (empty register, create form, pending register, protected review, approved register, revoke confirmation) across EN/FR, light/dark, 1440/1180/390, plus three actual state transitions. Every matrix showed zero horizontal overflow and no browser page errors. Visual review included individual full-size desktop and French dark phone, plus all contact sheets. Register was then refined to grouped responsive provider/account/date/status columns, keeping controls and data unchanged; final register captures supplied separately.

Actual synthetic PostgreSQL browser: finance officer submitted from French dark phone, HTTP 201; independent reviewer logged in and approved, HTTP 200; finance officer revoked, HTTP 200. Final DB check `revoked|provider_clearing|0|0`: revoked version, permanent clearing classification retained, zero journal entries, zero payments. No payment credentials, provider network or live data used.

## Self-review against the guide

- 03/05: shared attached tabs, existing shell/nav, compact chiseled panel and shared native dialog/combobox/date field. No new global tokens or native select controls. No redundant balance calculation or duplicate sidebar.
- 04: canonical bilingual UI text and localized dates. Provider proper names and authored account names are not translated. Masked provider identity only; no fictional production rate or account code.
- Separate permission roles, immutable review and exact context/revision values are rechecked server-side; stale or forged inputs, non-named reviewer and cross-entity reads refused in actual tests.

## Data

No migrations, no seeders modified by this UI slice. Existing provider-clearing policy migration and exact accounting role evidence remain authoritative. Local checks used only a new loopback PostgreSQL cluster and named synthetic scratch DBs, not owner `elcomware` or live data. No chart accounts are created by the configuration UI; synthetic fixture prepared an eligible pre-existing account only for testing. Review/revoke changes were scratch only.

## Speed

Cursor register fetches at most 26 versions (25 shown), batched ledger/member lookups. Eligible ledger selector search returns at most 40 accounts using tenant/entity-qualified SQL anti-existence checks, not per-account N+1. At most one previously classified account is revalidated by canonical evidence. Reviewer search returns up to 40 verified global-access managers; exact named validation filters to one reviewer. No new cache or queue. Account options and context loaded when modal opens; unrelated Bank and cash data not fetched for selected configuration view. No global latency benchmark claimed.

## Questions and gaps

The integrated base `5841530e` independently reports `Missing foreign-key indexes: 1` on `commerce_guest_challenges.registered_user_id` (`commerce_guest_challenges_registered_user_id_foreign`), outside this slice. The earlier `dcfa8030` scratch audit had zero. Reported to the integrator; the unrelated additive correction is already assigned to #445. No duplicate migration or bypass in this patch.

A configured selected merchant identity and existing eligible ledger accounts plus an independent reviewer are prerequisites. This does not configure secret delivery, provider transport, checkout activation, receivable-income policy, capture/payout, or legal/accounting approval of real business data. Existing independent payment/capture controls remain disabled and separate. No deployment or production configuration change.

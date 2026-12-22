# M1 · PostgreSQL reference numbering concurrency proof

## Goal

T02 requires unique references even when users create records concurrently, separate counters by organization and scope, restart by configured period, and reuse a number if the enclosing save rolls back. The earlier SQLite test exercised separate transactions serially. This rehearsal uses actual independent PostgreSQL client processes and the application ReferenceNumbers contract.

## Verification

- PostgreSQL 17.12, PHP 8.4.28, disposable loopback database elcomware_freshcheck with migrations and seeded synthetic data. Application source includes the current release maturation changes; the reference allocator itself is unchanged.
- Two unique synthetic organizations provisioned through the normal organization contract. Eight workers each commit five project reference allocations concurrently for the same scope QA. No invoice, payment, accounting posting or real records created.
- All 40 references unique and consecutive QA-01 through QA-40.
- Deliberately roll back the next allocation; subsequent committed allocation returns QA-41 again.
- Other scope QB and a separate organization using QA start independently at 01.
- Yearly proposal sequence crosses 2026/2027 and returns to 2026: PRO-2026-0001, PRO-2027-0001, PRO-2026-0002.
- The same output was obtained on the initial and formatted permanent probe, with script syntax verified.

## Reproduce

The two scripts in scripts/agent/numbering-concurrency.php and numbering-concurrency.py require an explicitly isolated seeded PostgreSQL testing database named elcomware_freshcheck, loopback host, no DB_URL override, array mail, sync queue, and test credentials. Run from the configured local testing environment:

    python3 scripts/agent/numbering-concurrency.py "$PWD"

Set PHP_BINARY only if the local PHP executable is not on PATH. Each run creates two new uniquely prefixed synthetic fixture organizations and advances only their synthetic counters. Do not run against real data; the PHP guard refuses other databases and environments.

## Remaining

This proves the concurrent core allocation path for non-financial document types, not the integrity of all T02 adopters, historical imports or finance posting. Existing per-entity/fiscal-year, pattern checks, UI and task adoption tests still require exact final acceptance. No code behavior change in this slice.

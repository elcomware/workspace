# L04a · First editorial draft intake

## Scope

Draft-only import from the versioned review manifest for the existing Elcomware organisation and primary site. Read-only by default, requires an explicit current authorised editor and exact manifest fingerprint to apply. Four bilingual draft entries (home, three service summaries); no publication, demo data or external calls.

## Verification

- SQLite and dedicated PostgreSQL: 1 test / 20 assertions each; dry run, exact retry and refusal of conflicts.
- Scoped PHPStan: 0 errors; Pint and module boundary checks passed.
- Hosted source CI: [51378706451](https://github.com/elcomware/workspace/actions/runs/51378706451), successful at `3adb71bde759416eca9cc25aae144f15f289306e`.

## Remaining

All other public copy, dynamic offers, assets, prices, privacy, contact details and claims require full review. Media intake and publication remain separate. Repeat on isolated staging, with exact approved content and owner sign-off before switching the public website. No migration, workflow or lockfile changes, no live deployment.

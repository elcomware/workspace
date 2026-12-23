# L04b · Private launch media intake

## Scope

Eight fixed repository-owned assets are verified against the versioned review manifest and staged through the existing private media library. The default is read-only; intake requires the explicit authorised editor and exact manifest fingerprint. No public copies, page attachment, demo records or publication.

## Verification

- SQLite and dedicated PostgreSQL: 1 test / 38 assertions each, including exact originals, private storage, repeat without duplicates and six private rendition job dispatches.
- Scoped PHPStan: 0 errors. Pint and module-boundary checks passed.
- Hosted source CI: [51380563193](https://github.com/elcomware/workspace/actions/runs/51380563193), successful at `06b103eb6acdcd15f7aa718f5e79615df0b40ebc`.

## Remaining

Real rendition worker processing, editorial placement and rights review, owner-approved publication and the isolated staging rehearsal remain open. No migration, workflow or lockfile changes; no live deployment or DNS change.

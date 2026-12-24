# R2b · Domain translation catalogues

## Delivered

- One canonical authoring source: 25 matching domain JSON files per language (4,652 keys each).
- Deterministic generated native Laravel JSON dictionaries; existing PHP translations and React
  translation transfer continue using their native contract. Native PHP group translation files are
  unchanged. No application runtime compilation.
- Explicit check/write command, source ownership guide and regression tests reject duplicates,
  missing locale/domain keys, placeholder mismatch or stale generated output.
- Dynamic/unattributed keys retained in reference-review; none removed. No new locale enabled.

## Verified

- All English and French key/value pairs match the prior R2a dictionaries exactly, independently
  compared after parsing. Their sorted JSON SHA-256 hashes match before and after:
    - EN: `84ba56ef1c068b8c476b64ff877d3ab5189559d210557bd63e903a8242978fc9`
    - FR: `82d0826777df21f7b1008bc3ffbbe86efce14b64f2fb99fe786ecdaa5b21642c`
- Catalogue generator check passes; focused PHPUnit/Pest suites 11 tests, 190 assertions,
  including transfer, public route language, native formatting and canonical catalogue rules.
- Full frontend format/lint passes (1,115 formatted files; 477 linted); client build compared
  byte-for-byte to R2a: 378 assets unchanged. Scoped PHPStan zero errors; scoped Pint passes.
- Initial local formatting integration test failed before assets were built; after the actual client
  build, the entire focused suite passed. This is an authoring refactor, not a UI redesign or
  further transport/latency claim.

## Remaining

- Convert legacy inline bilingual strings to canonical keys by feature, expanding the public
  route-owned translation pack as needed. User-authored CMS text is not translated by this script.
- Further locales require separate application-level locale, routing and formatting support.

No workflow, lockfile, migrations, live content or deployment changes.

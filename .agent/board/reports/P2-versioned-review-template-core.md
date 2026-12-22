# P2 · Versioned assessment template core

## Scope

Validate and publish bilingual assessment definitions without altering existing annual reviews. A draft may be edited; each published version is an independent snapshot for a future review cycle.

## Implementation

- Version-one JSON definition: stable section/question keys; EN/FR labels with fallback; performance and optional development axes; People/Process/Purpose tags; configured self/peer/manager weights; single/multiple choice, numeric/rating, short text and rich text types; qualitative, choice, numeric and human rubric scoring.
- Exact fixed-point percentage weights (four decimal places) per scored question, section, axis and reviewer role; qualitative questions contribute no score. Choice mappings use explicit option scores or exact combination sets plus explicit otherwise score; numeric scoring stores an ordered range and direction; rubric levels have distinct scores. Explicit N/A policy. Bounded structure and payload, unknown fields/types rejected, no executable HTML or auto-grading. Draft sums can be incomplete; publish enforces required labels, weights and definitions.
- Two tenant-scoped tables: editable root draft with monotonic revision and append-only published snapshots with unique version per template. Current active manager permissions and scoped lookup on every action; transactional root row lock, stale revision rejection, independent immutable Eloquent versions and audit summary. No lock/dependency changes or legacy review mutation.

## Verification

- Red: validator and template draft/publish actions did not exist. Green SQLite and PostgreSQL 17: five tests, 50 assertions. Positive bilingual exact fractional weights, unscored template, invalid ranges/totals/labels/option keys/choice sets/rubrics/types/unknown fields/N/A, strict weight/boolean/version inputs, incomplete draft rejected on publish, current/other tenant role checks, stale draft and repeat publication, old version unchanged and Eloquent update/delete denied, two distinct audit events.
- PostgreSQL JSONB canonicalizes object-key order; test compares canonical object keys with strict value types and preserves list order. All PHPStan checks zero errors, Pint passed. Exact hosted checks and independent review required.

## Remaining

Template catalogue and usable builder, safe structured rich-text responses and actual Tiptap roundtrip, simultaneous publish verification, P3–P7 and existing M0–M6. No appraisal creation or P2 completion yet.

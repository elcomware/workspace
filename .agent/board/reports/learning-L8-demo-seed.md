# L8 — Guarded learning demonstration data

## Delivered

The Learning module now has an idempotent local/testing seeder using the existing module seed lifecycle. The Media module provides a separate guarded contract for known original fixture assets; no arbitrary file path can be requested. Both boundaries require the synthetic Elcomware Studio context. The Learning seeder skips any existing learning curriculum rather than overwriting it.

Three original bilingual programmes and courses include actual outcomes, teaching plans, private cover photographs, an original silent instructional slide video with two timed caption tracks, assessments, enrollments, marking, completion records, personal notes, current and future sessions, and observed synthetic attendance. A separate self-paced offering is included. The existing demo client also has project access, learning progress and completed course records. The local PDF certificate is issued only for a synthetic learner and a local or .test verification origin. The seeded media remain private, not production catalogue claims.

## Verification

Full local Pest: 1,025 passed, 126 skipped, 23,319 assertions. Focused guarded seeder: 1/27, including idempotent rerun, actual learner portal/report access, local credential artifact and production-environment refusal. Real fresh PostgreSQL migration and full default module seeding passed; rerunning Learning left the data unchanged (10 grants, 4 recorded completions, 1 ready certificate, 9 attendance observations). Zero missing FK indexes. PHPStan, Pint, formatting/lint and module isolation (zero references) passed; Composer module autoload mapping updated without touching lockfiles.

Real PostgreSQL browser walkthrough signed in as the demo manager and client, loaded the actual three cover assets, original educational video/captions, private learning notes, staff and learner workspaces, and downloaded an actual PDF certificate. The private screenshots establish working flows; the remaining raster fidelity and dedicated screens are tracked separately, not represented as completed.

## Staging follow-up

Before first real training, test an original five-minute H.264/AAC MP4 (roughly 34–41 MB within the existing 50 MiB application limit) with transcript and captions. Confirm readability and seeking on actual phones, and clear over-limit rejection on the protected ARM/Tunnel staging host. Local WebM/MP3 and WebVTT proof does not establish this deployment/device gate. No live account, payment, deployment, provider connection or production demo data.

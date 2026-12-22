# P1 · Explicit, correct reviewer assignment

## Scope

Individual annual review setup only. Never substitute an arbitrary colleague if the recorded manager is missing or ineligible.

## Implementation

- Suggest the recorded manager only when present among the eligible staff and not the subject.
- Require explicit peer selection; changing the subject or manager clears the stale peer. Exclude the subject and manager from peers and allow deliberate manager override.
- Add a concise bilingual help tip; keep the existing backend authorization and review workflow.

## Verification

- Actual seeded Chromium regression failed before the fix: Amina had no recorded manager but Kofi was preselected.
- After the fix, 12 EN/FR × 1440/1180/390 × light/dark combinations passed. Roster test verified Kofi's recorded manager Amina, Amina's unassigned manager/peer, deliberate selections, duplicate exclusion, reset, and override.
- Actual isolated annual workflow passed: create, attach evidence/reset, three ratings, moderation, release, acknowledgement. No real employee records or provider delivery.
- Frontend formatting, TypeScript and production client/SSR build passed. Exact candidate hosted checks and separate review required before merge.

## Remaining

Dated roster contracts, collective selection and review scope preview, questions, weight and moderation extensions, goal contribution validation and canonical strategic rollup remain in P1–P7. This is not complete P1 or M2.

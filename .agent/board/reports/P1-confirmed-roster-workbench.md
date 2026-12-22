# P1 · Confirm and reopen the reviewer roster

## Scope

A People manager can prepare and confirm the actual dated roster with chosen manager and peer, explicit manager override reason and a recorded proposal. The confirmation does not open any individual or collective appraisal.

## Implementation

- Inline per-colleague editor using the existing register, shared Combobox and Button. Show unresolved selections and count ready assignments. Fill only missing peer slots in bulk; never assign a peer to themself or the current manager. Changing a manager clears a conflicting peer and requires a fresh reason when overriding.
- Submit the full exact preview with CSRF protection and current assignment choices. Disabled incomplete/busy states, actual error feedback and deliberate refresh. Guard unsaved changes on date/scope changes and navigation instead of silently discarding.
- Reopen the signed-in confirmer's latest proposal for the exact current tenant and preview fingerprint, with one indexed SQL query and private no-store response. Do not show a stale proposal or another actor's reasons. Hydrate confirmed assignments, reason and proposal number after page or language reload; no browser storage of assignment details. Each new confirmation records its expected predecessor; a retry of the latest content returns the same revision, while deliberate reversion after a different revision appends another. An actor-row lock serializes competing revision confirmations. Block Inertia navigation during a pending confirmation.

## Verification

- Initial actual browser test failed because the reviewer editor did not exist. After implementation, actual isolated PostgreSQL seeded browser selected all three staff and explicit manager override; bulk fill never selected the subject as their own peer. Confirmed actual proposal 1 and the repeated identical confirmation returned the same ID. A later actual French locale/dark phone change exposed missing rehydration, now fixed.
- Final actual Chromium: proposal 6 persisted with predecessor 3, three entries, one override reason and one audit event (independent SQL read). A declined scope-change discard preserves the unsaved reason. French dark phone reopened the exact confirmation and override reason after locale switch; desktop and phone screenshots inspected. No real staff data, emails or appraisal creation.
- Existing preview regression passed 12 EN/FR × 1440/1180/390 × light/dark combinations, individual/team/unit descendants/current/historical scope, network failure/retry and delayed A→B→A. Existing annual workflow also passed all 12 views and actual create/evidence/three assessments/moderation/release/acknowledgement.
- Red: a confirmed roster GET previously omitted its saved proposal. Green SQLite 5/92 and separate PostgreSQL 8/122 with earlier contracts, including current actor's saved snapshot, other authorised actor and stale-preview denial of prior snapshot, exactly one read query. Independent review found X→Y→X previously returned old X even though reopening returned Y; added failing regression and append-only revision semantics. Actual simultaneous PostgreSQL writers with a shared predecessor: one created, one stale; winner retry returned same ID; two total proposals/entries/audits including base, latest winner. Reproduce using `python3 -P scripts/agent/roster-confirmation-concurrency.py PATH_TO_WORKSPACE` on the isolated test database. PHPStan zero, Pint, frontend format/lint, TypeScript and production client/SSR build passed.

## Remaining

P5 still needs confirmed-roster selection/launch, simultaneous-writer launch tests, immutable template versions and actual collective evaluations. P2–P7 and M0–M6 remain open. This is a proposal, not a launched cycle or production release.

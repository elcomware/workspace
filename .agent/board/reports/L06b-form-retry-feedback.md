# L06b · Public form wait and retry feedback

## Scope

Both contact and careers display clear localized wait/retry instructions for a standard rate-limit response without discarding answers or treating it as an invalid application. Contact retains its request identity and centers the focused alert above the mobile rail. Existing intake, validation and permission rules remain unchanged.

## Verification

- Production SSR and TypeScript build passed.
- Actual isolated PostgreSQL/Chromium test of ordinary contact and careers forms in English desktop (1180 px) and French mobile (390 px). Four single synthetic responses intercepted before application intake; the entries stayed filled, the contact alert received focus and was visibly centered. No backend submission, mail, external traffic or repeated requests. Four final screenshots reviewed; corrected initial mobile visibility.
- Hosted source CI [51403666128](https://github.com/elcomware/workspace/actions/runs/51403666128) successful at `8c46803d5d12d071d47442bfc2825579a37011f5`.

## Remaining

Actual approved staging visitor policy shared cache and any separately chosen human verification provider need qualification. No live app, DNS or external service change.

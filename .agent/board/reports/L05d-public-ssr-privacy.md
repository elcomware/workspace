# L05d · Anonymous public SSR and process log boundary

## Scope

Production SSR gateway only dispatches normal anonymous marketing pages. Private/signed-in/login/layout-preview pages stay client-rendered and disabled SSR remains disabled. Fixed production SSR supervisor drains raw child streams, passes a minimal non-credential environment, emits only generic lifecycle and diagnostic chunk counts, and reports process exit to supervision. Existing Vite loopback binding remains in effect.

## Verification

- Isolated SQLite SSR boundary test red before implementation and then green; related local tests 7/208. Positive anonymous EN/FR dispatch and negative ordinary private/login/preview/disabled states, no actual external request. Scoped PHPStan 0 and Pint passed.
- Node synthetic child-log test red before wrapper then 1/1 pass, including no synthetic raw diagnostic/credential leakage.
- Actual isolated PostgreSQL and supervised Node, local socket table confirmed loopback-only port and private health response. Both English and French about pages contained rendered main HTML before JavaScript, then ordinary Chromium views with no page errors. Both screenshots visually inspected; process output was fixed lifecycle text only.
- Hosted source CI [51402191481](https://github.com/elcomware/workspace/actions/runs/51402191481) successful at `187dd7e01c1e57da3c5b790e475108ec96a20ac6`.

## Remaining

Actual production container process namespace, resource limit, supervised restart and host staging verification still required. No live SSR activation, deployment or DNS change.

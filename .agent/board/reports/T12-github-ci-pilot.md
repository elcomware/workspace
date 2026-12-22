# GitHub · Check an exact commit

## What I did

Added a default-off, read-only GitHub Actions pilot in Integrations. It checks a full commit ID against one operator-approved workflow and repository in the current workspace. The latest workflow run and attempt determine the result: running, passed, did not pass, no matching run, or unavailable. No workflow, repository, installation or account selectors are accepted from the browser.

## Checks

Exact base `3d1392345f78a6e081db33d0e3200cfddb0ed5e8`. Red: missing GET returned 404 and POST 405. Final SQLite Integrations suite: 20 passed, 309 assertions. Real PostgreSQL 17 focused: 6 passed, 77 assertions, synthetic DB and HTTP responses. Exercised synthetic standard OpenSSL signature verification, exact request scope, no provider traffic when denied/unconfigured, latest run and attempts, incomplete or wrong SHA responses, 429, suspended installation, revoked membership and replaced binding. Scoped PHPStan 0; Pint passed; frontend 744 formatted and 406 linted, no warnings/errors, full TypeScript and production build passed. A separately generated Laravel config cache contained only the mounted key file path, not PEM bytes; inline/oversized values cannot make a provider request. The exact seven-path source patch applied without conflict in a temporary index based on main `5a1c5123f1258977128d32de1769cbc4a29abcc6`; all 11 French values have no collisions. No hosted CI claim.

## Screenshots

Actual Chromium used the exact rebuilt app and a temporary FR catalog overlay. `github-ci-en1440.png` and `github-ci-fr390.png` show real pending and nonpassing results from local provider fakes. A newer active or failed run beat older success. Also verified no run, unconfigured workspace, canonical exact-commit JSON, trusted constructed link without opening it, no phone overflow, JS errors or off-origin browser requests. The French help button exposes a localized accessible name; keyboard focus opens the translated tooltip, and Escape dismisses it.

## Self-review against the guide

Existing Integrations navigation and shared Panel, Input, Button and HelpTip. A tenant with no valid binding says not configured. Connection glyph is the existing neutral one, not a fake GitHub logo. English strings and 11-key FR mapping separate from the shared catalog for safe staging.

## Data

No storage of provider credentials, results or repository records. Private/no-store. App assertion and narrowed installation token are ephemeral server-side only. Permissions and immutable binding are rechecked after outbound steps. Provider payload URLs, source, logs, artifacts, releases and write endpoints are not used. The configured App is allowed to mint a short-lived token for GitHub API authentication, not perform a workflow or repository mutation.

## Speed

Explicit manual check, throttled; at most four fixed GitHub requests, no redirects, short timeouts, no polling. At most 100 matching rows must be complete; incomplete or malformed result is unavailable rather than potentially reading an older green run.

## Questions and gaps

No live provisioning or traffic. Deployment requires operator approval to create/install a suitable private GitHub App for the approved GitHub organization, choose **only** the approved repository, grant Actions read and implicit Metadata read, and configure the exact workflow ID. Under the approved deployment/secret manager set `GITHUB_CI_ENABLED=true`, mount the PEM in a runtime secret file, readable only by the deployment account, and point `GITHUB_CI_APP_PRIVATE_KEY_FILE` at its absolute path, and provide `GITHUB_CI_BINDINGS` as a JSON object keyed by immutable internal organization ID. Each value has numeric `app_id, installation_id, account_id, repository_id, workflow_id` and verified `owner, repository` slugs. Do not copy credentials into GitHub, the chat, browser props or logs; one pinned repository cannot be assigned to multiple workspaces. Deploy configuration per environment, not shared blindly across databases. Then a separately approved staging-only smoke test may verify the exact SHA that Actions checked; a PR merge SHA is not necessarily the source branch SHA. An authentic mark can be considered on the live authorized integration under GitHub’s guidelines; the neutral icon remains here.

Official references: [GitHub App JWT](https://docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/obtaining-a-json-web-token-jwt-for-a-github-app), [installation tokens](https://docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/generating-an-installation-access-token-for-a-github-app), [workflow runs](https://docs.github.com/en/rest/actions/workflow-runs), [brand policy](https://brand.github.com/foundations/logo).

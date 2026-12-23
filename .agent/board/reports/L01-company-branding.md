# L01 · Consistent Elcomware customer-facing branding

## What I did

The default application name, email sender name, frontend title suffix, team/client sign-in brand, staff navigation heading and printed finance-report label now use Elcomware. New personal Google calendars use Elcomware Tasks. Role descriptions remain separate from the company identity. Changes cover `.env.example`, `config/app.php`, `config/mail.php`, `resources/js/app.tsx`, auth/login and staff-navigation, printed Finance report, Google transport and its tests. Existing explicit environment settings and stored records are unchanged. Production configuration must explicitly specify the launch names and independent cache/session/Redis namespaces.

## Checks

- Exact source `46c8befe81b38dc5bda33669d5085b47751a84f5`: [hosted CI 51373628543](https://github.com/elcomware/workspace/actions/runs/51373628543) completed with conclusion `success`.
- Local scoped PHP Pint and VP: passed, 4 TS/TSX files lint clean. TypeScript and production client/SSR build exit 0. Branding regression 2 passed, 13 assertions; existing mocked calendar transport/entrypoint 16 passed, 157 assertions. Isolated Laravel bootstrap: `Elcomware | Elcomware` for app name and mail sender.
- Exact disposable PostgreSQL/SSR Chromium: team and client sign-in at 1180 and 390, all four document titles respectively `Team sign-in - Elcomware` and `Client sign-in - Elcomware`. Actual brand text Elcomware (uppercase CSS), no legacy compound visible in body. One ordinary synthetic staff sign-in: `Dashboard - Elcomware`. No page errors or external provider calls. Initial harness compared rendered uppercase against literal title case; rerun verified the actual DOM text and passed.

## Screenshots

Four actual local screenshots, team/client 1180/390. Client mobile visually reviewed. Local testing shows the intentional test-only demo account panel; production admission and suppression remain their existing separate controls.

## Self-review against the guide

No changes to sign-in routing, permissions, data handling, locale choices or layout. Brand default and presentation only.

## Data

No migrations, real data, mail or calendar delivery. Local test fixture with temporary isolated PostgreSQL, array mail and synchronous queue. No secrets added to version control.

## Speed

No new queries, cache writes or requests.

## Questions and gaps

Production runtime/build environment must use `APP_NAME`, `VITE_APP_NAME` and `MAIL_FROM_NAME` consistently, with explicit separate production and staging namespace values. Owner will supply approved sender address and host configuration out of band. No deployment or final launch readiness claim.

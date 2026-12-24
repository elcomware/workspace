# 01 · The project

Elcomware Workspace: one Laravel application (a modular monolith) that runs a company end to end:
strategy, sales, delivery of client projects, finance, people, publishing and a client portal.

## Stack

| Part          | Technology                                                                                                                 |
| ------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Backend       | PHP 8.4, Laravel 13, nwidart/laravel-modules                                                                               |
| Frontend      | Inertia 3, React 19, TypeScript, Tailwind 4 (plus plain CSS files per module)                                              |
| Database      | PostgreSQL. Dev database `elcomware`; scratch database for fresh installs `elcomware_freshcheck`                           |
| Tests         | Pest (`vendor/bin/pest`)                                                                                                   |
| Static checks | PHPStan (`vendor/bin/phpstan`), Pint (`vendor/bin/pint`), TypeScript (`npx tsc --noEmit`), vp / vite-plus (`npx vp check`) |

## Where things are

| Path                                                                    | Contents                                                                                                                                                                                                                                |
| ----------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Modules/<Name>/`                                                       | One business module: `app/` (Actions, Http/Controllers, Models, Policies, Providers, Services), `routes/web.php`, `database/migrations`, `database/seeders`, `resources/js/Pages`, `resources/js/Components`, `resources/css`, `tests/` |
| `app/Contracts/<Area>/`                                                 | Interfaces that modules use to talk to each other (see 02)                                                                                                                                                                              |
| `app/Support/`                                                          | Small core helpers shared by everything                                                                                                                                                                                                 |
| `resources/js/components/design-system/`                                | Shared UI kit. Use it; extend it only additively                                                                                                                                                                                        |
| `resources/js/lib/format.ts`                                            | The only date, money and number formatter                                                                                                                                                                                               |
| `resources/css/design-system/tokens.css`                                | Design tokens (font sizes, radii, control heights)                                                                                                                                                                                      |
| `resources/css/design-system/cuts.css`, `shell-refine.css`, `suite.css` | Theme colours and the chiselled surface tokens                                                                                                                                                                                          |
| `resources/js/components/workspace/staff-navigation.ts`                 | The main sidebar                                                                                                                                                                                                                        |
| `tests/Unit/ModuleIsolationTest.php`                                    | Fails if a module imports another module                                                                                                                                                                                                |
| `scripts/agent/xmod.php`                                                | Prints the number of cross-module references (must be 0)                                                                                                                                                                                |
| `scripts/agent/tokenize.py`                                             | Checks CSS uses tokens for font sizes and radii (must print `TOTAL {}`)                                                                                                                                                                 |
| `docs/`                                                                 | Read-only reference: architecture notes, brand assets, the v11 prototype. Never build in it                                                                                                                                             |

Modules today: Access, Catalogue, Communications, Delivery, Documents, Finance, Integrations,
Marketing, Media, Operations, Payroll, People, Performance, Portal, Publishing, Reporting, Sales,
Strategy, Support.

## Running the app

The app is served at http://localhost:8000 (already running on the owner's machine; do not start a
second server on the same port). The machine is heavily loaded: pages can take 5 to 15 seconds.
Wait for them; a slow page is not a bug in your code.

| Who    | URL                          | Login                                                    |
| ------ | ---------------------------- | -------------------------------------------------------- |
| Staff  | http://localhost:8000/login  | test@example.com / password                              |
| Client | http://localhost:8000/portal | client@lome-academy.example / password (wait about 12 s) |

The login form allows 5 attempts per minute. Staff workspace URLs look like
`/work/elcomware-studio/<module>`.

## Databases

- `elcomware`: the owner's development data. Only additive migrations and idempotent seeders.
- `elcomware_freshcheck`: run fresh installs here to prove a clean install works. Use **only** the
  safe procedure in [06-checks-and-report.md](06-checks-and-report.md) (it confirms the database
  name before wiping and keeps the files out of the development storage folder).
- `psql` is not installed. Inspect data with `php artisan tinker`.

## Browser screenshots

Use the ready-made script; do not write your own:

```sh
npm install --no-save playwright-core@1.66.0     # once; does not change package.json
node scripts/agent/screenshot.mjs storage/agent-review/t01 \
  entities=/work/elcomware-studio/access/entities \
  rules=/work/elcomware-studio/jurisdictions
```

It logs in as the staff user (or the client with `LOGIN=client`), captures every page in light and
dark at 1440, 1180 and 390 px, warns when a page is wider than the window, and writes an
`index.html` gallery in the folder. Screenshots of a panel or dialog that needs a click: copy the
script into your task folder and add the click before the capture. `storage/agent-review/` is
ignored by git.

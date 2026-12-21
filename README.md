# Elcomware Workspace

Building customised solutions that help people work better.

This repository is the Laravel starter for the public site, team workspace and future client portal. The application runs at the repository root. [Development setup](docs/Setup.md) · [Application map](docs/Application-map.md) · [Learn with Media](docs/Media-walkthrough.md) · [Architecture](docs/Architecture.md) · [Database design](docs/database/README.md) · [Media plan](docs/Media.md) · [Version 11 reference](docs/prototype-v11/README.md)

## What runs now

- Elcomware landing page, registration, email verification, recovery, passkeys, authenticator-based two-factor authentication and profile settings.
- Private profile photos, preferred regional format and time zone, appearance controls, an authenticated dashboard, a Tiptap notebook and an ECharts seven-day activity chart.
- Laravel 13, PHP 8.4, Inertia 3, React 19, TypeScript, Tailwind CSS 4, PostgreSQL, Redis, S3-compatible storage, Reverb, Pest, Docker Compose and GitHub Actions. Dependency versions are pinned in both lockfiles.
- Organisation and membership tables are ready for access-control work. Registration creates a personal account only. The first [Media module](Modules/Media) supports private libraries and nested folder creation. Uploads, sharing and the other business modules remain planned.

## Quick start

Install PHP 8.4 with the extensions listed in the [setup guide](docs/Setup.md), Composer 2, Node.js 24 and Docker Compose v2. Start from a fresh checkout with available ports. These commands work in PowerShell and Bash.

```sh
composer install
php -r "file_exists('.env') || copy('.env.example','.env');"
docker compose up -d --wait pgsql redis mailpit
composer setup
php artisan serve --host=127.0.0.1 --port=8000
```

Open [localhost:8000](http://localhost:8000), register and use [Mailpit](http://localhost:8025) to verify the account. Use a local database only. For Laragon without Docker, storage configuration, tests, shutdown and troubleshooting see [Setup](docs/Setup.md).

## Development boundary

This is a development starter. Never copy the demo sign-in system, credentials, database, private keys or session state into production. The old prototype is isolated under docs and is excluded from the Laravel build. Point the web server at public only. The additional [proposed SQL](docs/database/proposed.sql) is for disposable schema reviews. Laravel migrations remain authoritative.

Based on the [Laravel React starter kit](https://github.com/laravel/react-starter-kit). See [attribution](docs/Attribution.md).

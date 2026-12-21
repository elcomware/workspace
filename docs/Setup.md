# Developer setup

Use the repository root in VS Code. On Windows a suitable folder is C:\laragon\www\workspace. Serve public only. If you already have an older clone, run the following once after committing or stashing local changes.

~~~sh
git remote set-url origin https://github.com/elcomware/workspace.git
git pull --ff-only
~~~

## 1. Check your tools

Use PHP 8.4 CLI, Composer 2 and Node 24 with npm. Enable pdo_pgsql, pdo_sqlite, sqlite3, mbstring, openssl, tokenizer, fileinfo, curl, XML, DOM, ctype, filter, session, iconv and JSON. Enable zip or install unzip. Use the Laragon terminal to confirm the active versions. On Windows run where.exe php if there are several installations.

~~~sh
php -v
php --ini
php -m
composer --version
node -v
npm -v
composer install
php -r "file_exists('.env') || copy('.env.example','.env');"
~~~

## 2. Choose local services

**Docker with host PHP** is the default. Docker Desktop on Windows needs its Linux container engine. Development ports bind to loopback. Start dependency services only. Do not start another copy of a database already using those ports.

~~~sh
docker compose up -d --wait pgsql redis mailpit
docker compose ps
~~~

**Laragon without containers.** Create a local PostgreSQL login and an empty UTF-8 database owned by that login. Set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env. Use a running local Redis server or set CACHE_STORE=database and QUEUE_CONNECTION=database. Use local SMTP or MAIL_MAILER=log and read verification links in storage/logs/laravel.log. Keep this log private.

**Quick SQLite evaluation.** Set DB_CONNECTION=sqlite, remove DB_DATABASE and DB_URL from .env, choose the database queue and cache options above and use MAIL_MAILER=log. Run the following once.

~~~sh
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
~~~

## 3. Install the application

~~~sh
composer setup
php artisan serve --host=127.0.0.1 --port=8000
~~~

Setup creates a missing environment file, initializes an empty app key, applies migrations, links `public/storage` to `storage/app/public`, restores npm dependencies and builds assets. Keep your original key on later deployments. If you clone or pull an older checkout without the symlink, run `php artisan storage:link` once. Open http://localhost:8000 and register. For email verification check http://localhost:8025 or your configured mail log. Verify your account, create a private note, try the chart, and change your settings. Use a second user to verify isolation. Passkeys require localhost or HTTPS.

For active development run npm run dev in a second terminal. Run php artisan queue:work in a separate terminal for queued work. After editing .env, clear stale settings with php artisan config:clear and restart the relevant processes.

### Try the Media module

Sign in with a verified test account. Replace the sample address with its email and run this once in a second terminal.

~~~sh
php artisan media:demo learner@example.com
~~~

Open **Media** from the sidebar. See the [walkthrough](Media-walkthrough.md) to create nested folders and test the access boundary. Each run provisions another isolated practice organisation. The command is available only in local and testing environments.

### Module convention

The app uses `nwidart/laravel-modules` 13 for Laravel 13. Generate a module with `php artisan module:make Name`; its provider is declared in `Modules/Name/module.json`, Composer autoloading reads `Modules/*/composer.json`, and enabled modules are recorded in `modules_statuses.json`. Keep shared identity, layouts and common React controls in Laravel core. Put each module's routes, models, migrations and React pages under `Modules/Name`; module pages automatically use the core Inertia shell and layout. Run tests with Pest.

## 4. Optional services

- **S3.** Private local files are the default. Start docker compose up -d rustfs, open http://localhost:9001 and use the development credentials from compose.yaml. Create a private workspace bucket. Set FILESYSTEM_DISK=s3, AWS_ACCESS_KEY_ID=sail, AWS_SECRET_ACCESS_KEY=password, AWS_BUCKET=workspace, AWS_USE_PATH_STYLE_ENDPOINT=true and AWS_ENDPOINT=http://127.0.0.1:9000. Use a fresh profile or migrate existing files before switching disks. Never use these local example credentials outside development.
- **Reverb.** Set BROADCAST_CONNECTION=reverb. Generate two independent values locally with php -r "echo bin2hex(random_bytes(24)), PHP_EOL;" and assign them to REVERB_APP_KEY and REVERB_APP_SECRET. Only the public key goes to Vite. Rebuild assets, start php artisan reverb:start and php artisan queue:work in separate terminals and open two sessions for the same account. Saving a note should update the second dashboard. Keep the local origin allowlist narrow.
- **Server rendering.** Set INERTIA_SSR_ENABLED=true, run npm run build:ssr then php artisan inertia:start-ssr. Verify with php artisan inertia:check-ssr. Local client rendering is the default.
- **Containerized PHP.** The Sail application service is optional. Inside it use pgsql, redis, mailpit and rustfs as hostnames and configure APP_URL to match APP_PORT. Browser endpoints still use localhost. Use the host-PHP path above on Laragon.

## 5. Verify and stop

~~~sh
npm run build:ssr
composer ci:check
~~~

The local test suite uses in-memory SQLite, array cache, synchronous queues and fake file storage. CI also checks Laravel migrations and the proposed schema against a disposable PostgreSQL database. Keep testing environment variables separate from persistent installations. Never run schema review SQL on your working database.

Stop foreground terminals with Ctrl+C, then run docker compose stop if you started the containers. This preserves local volumes. Run php artisan inertia:stop-ssr if you started a separate SSR server. To run the historic demo use [its own instructions](prototype-v11/README.md) from the archived folder and never expose its API.

## Production gate

Use a secret manager, HTTPS, private object storage, supervised workers, tested backups, an environment-specific mail provider and invitation-only staff access. Review policy enforcement, file scanning, audit retention and account deletion before handling real customer, employee or financial information. Set APP_DEBUG=false. Verify closed registration or a separate public onboarding policy before launch.

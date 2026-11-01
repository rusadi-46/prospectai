# Phase 2 installation and validation

## Prerequisites

- Existing Laravel 13 + React + Inertia + TypeScript application.
- Phase 1 ProspectAI MVP already merged.
- PostgreSQL and Redis configured and working.
- PHP extensions required by Laravel and the existing package.

## Install

Extract this package, then from the extracted `prospectai-phase2` folder run:

```bash
chmod +x scripts/install-phase2.sh
./scripts/install-phase2.sh
```

The installer targets `/home/detikcom/Projects/prospectai` by default. Override it when needed:

```bash
PROSPECTAI_PROJECT_DIR=/absolute/path/to/prospectai ./scripts/install-phase2.sh
```

The installer backs up files that it will replace under `.prospectai-backups/phase2-TIMESTAMP`, copies the additive source, and registers `routes/phase2.php` from `routes/web.php`. Review the backup and `git diff` before proceeding.

## Run migrations and clear cached routes/config

```bash
cd /home/detikcom/Projects/prospectai
php artisan optimize:clear
php artisan migrate
php artisan route:list --path=intelligence
```

## Run frontend build

The Phase 2 page uses the existing React/Inertia and Tailwind setup. Do not replace the existing `vite.config.ts` or `resources/css/app.css` as part of this install.

```bash
npm run build
```

## Start local services

Terminal 1:

```bash
php artisan serve
```

Terminal 2:

```bash
npm run dev
```

Terminal 3:

```bash
php artisan queue:work redis --queue=crawling,auditing,intelligence,default --tries=2 --timeout=360
```

Open `/intelligence`. Add a lead with a public website, then use the lead's crawl action or the Intelligence page's `Run intelligence` button.

## Verify

```bash
php artisan migrate:status
php artisan route:list --path=intelligence
php artisan test
```

Also inspect queue failures:

```bash
php artisan queue:failed
```

If jobs fail after code changes:

```bash
php artisan queue:restart
```

## Optional Lighthouse setup

```bash
npm install --save-dev lighthouse
```

Then add to `.env`:

```dotenv
PROSPECTAI_LIGHTHOUSE_ENABLED=false
PROSPECTAI_LIGHTHOUSE_BINARY=/home/detikcom/Projects/prospectai/node_modules/.bin/lighthouse
```

Keep it false for initial local testing. Only enable after confirming Chrome/Chromium is installed and the browser worker is isolated from private network targets. After changing `.env`:

```bash
php artisan config:clear
```

## Rollback

1. Stop queue workers.
2. Restore replaced files from `.prospectai-backups/phase2-TIMESTAMP` if necessary.
3. If the migration has been applied and you need to roll it back, inspect its effects first, then run `php artisan migrate:rollback --step=1` only if it is the latest migration batch and no later migrations depend on it.
4. Remove the `require __DIR__.'/phase2.php';` line from `routes/web.php` if rolling back routes.

Do not run `migrate:fresh` on a database containing Phase 1 data.

# Deployment notes (Ubuntu)

## Packages

Install PHP 8.3+, Composer 2, Node 20.19.4+, PostgreSQL, Redis and Nginx. Enable PHP extensions including `pdo_pgsql`, `curl`, `dom`, `mbstring`, `xml`, `fileinfo`, `intl` and `openssl`.

## PostgreSQL

Create a dedicated database and restricted user. Do not use the PostgreSQL superuser for the application.

## Redis

Use Redis for queue and cache. Restrict Redis to localhost/private network and require authentication where appropriate.

## Application

```bash
composer install --no-dev --optimize-autoloader
cp .env.prospectai.example .env
php artisan key:generate
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
npm ci
npm run build
```

Run queue workers under systemd or Supervisor. Horizon should be monitored and protected; do not expose its dashboard publicly without authorization.

Set `APP_DEBUG=false`, use HTTPS, configure trusted proxies, backups, log rotation, and least-privilege filesystem permissions.

## External services

Set Google Places and Claude credentials only on the server. Configure a verified mail domain with SPF, DKIM and DMARC. Initially use `MAIL_MAILER=log` until outbound email has been reviewed.

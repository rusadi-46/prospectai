# Runbook (local / staging)

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
# copy the keys you need from .env.prospectai.example into .env (DB, Redis, AI keys); never commit .env
php artisan migrate            # use a disposable DB first; never migrate:fresh on real data
php artisan db:seed            # settings + starter test user
php artisan prospectai:grant-permissions you@example.com
php artisan wayfinder:generate && npm run types:check && npm run build
php artisan test
php artisan schedule:work &   # menjalankan penghapusan data Google kedaluwarsa tiap hari (atau pasang cron `schedule:run`)
php artisan queue:work    # semua job memakai antrean 'default' kecuali diubah lewat PROSPECTAI_QUEUE_* / *_QUEUE
```

Safety: keep `MAIL_MAILER=log` until SPF/DKIM/DMARC are set and a human has reviewed the first real messages. Set `PROSPECTAI_INBOUND_WEBHOOK_SECRET` (long random) before exposing the webhook; without it the endpoint answers 503.
Rollback: restore the DB backup; migrations 2026_10_30 … 2026_11_06 each have `down()`.

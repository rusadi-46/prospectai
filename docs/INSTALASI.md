# Instalasi ProspectAI di server

Panduan untuk dua jenis server: [VPS](#a-vps-ubuntu-nginx) dan [shared hosting](#b-shared-hosting). Baca bagian syarat dan
`.env` dulu karena berlaku untuk keduanya.

> Ganti `contoh.com`, `/var/www/prospectai`, dan `USER` sesuai server Anda.

## Syarat

| Komponen | Ketentuan |
|---|---|
| PHP | 8.3 atau lebih baru, untuk web **dan** CLI |
| Ekstensi PHP | `pdo_pgsql`, `curl`, `dom`, `xml`, `mbstring`, `intl`, `fileinfo`, `openssl` |
| Database | **PostgreSQL saja.** MySQL/MariaDB gagal saat migrasi dan pencarian lead |
| Composer | 2.x |
| Node.js | 22.18 atau lebih baru, hanya di mesin yang menjalankan `npm run build` |
| Proses latar | Queue worker dan scheduler (Supervisor di VPS, cron di shared hosting) |
| Jaringan | HTTPS keluar (crawl website, Claude, Google Places, SMTP) |

## `.env`

Salin `.env.example` menjadi `.env` di server, lalu pastikan nilai berikut. Jangan pernah meng-commit `.env`.

```ini
APP_NAME=ProspectAI
APP_ENV=production
APP_DEBUG=false
APP_URL=https://contoh.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=prospectai
DB_USERNAME=prospectai
DB_PASSWORD=

QUEUE_CONNECTION=database
# Wajib lebih besar dari timeout job terlama (360 detik). Dengan bawaan 90 detik, job yang masih berjalan diambil lagi
# oleh worker lain, sehingga panggilan AI bisa terbayar dua kali.
DB_QUEUE_RETRY_AFTER=420
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true

# Biarkan "log" sampai pengiriman email sudah ditinjau; setelah itu isi SMTP.
MAIL_MAILER=log
# MAIL_MAILER=smtp
# MAIL_HOST=
# MAIL_PORT=587
# MAIL_USERNAME=
# MAIL_PASSWORD=
# MAIL_FROM_ADDRESS=halo@contoh.com
# MAIL_FROM_NAME=ProspectAI

# Claude: "api" memakai API key, "cli" memakai login Claude CLI di server.
PROSPECTAI_CLAUDE_TRANSPORT=api
PROSPECTAI_CLAUDE_API_KEY=
# PROSPECTAI_CLAUDE_MODEL=

# Opsional
# PROSPECTAI_GOOGLE_PLACES_KEY=
# PROSPECTAI_PAGESPEED_KEY=
# Halaman publik /audit-gratis aktif secara bawaan.
PROSPECTAI_FREE_AUDIT_ENABLED=false
```

Simpan salinan `APP_KEY` di tempat aman. Jika kunci hilang, data terenkripsi dan sesi tidak bisa dibaca.

## A. VPS (Ubuntu, Nginx)

### 1. Paket

```bash
sudo apt update
sudo apt install nginx postgresql supervisor git unzip composer \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-curl php8.3-xml php8.3-mbstring php8.3-intl php8.3-zip
```

Pasang Node.js 22 dari sumber resmi atau NodeSource. Versi Node bawaan distro biasanya terlalu lama.

### 2. User aplikasi dan database

Web, queue worker, dan Claude CLI dijalankan oleh satu user supaya izin file dan login CLI konsisten.

```bash
sudo adduser --disabled-password --gecos "" prospectai
sudo -u postgres createuser --pwprompt prospectai
sudo -u postgres createdb -O prospectai prospectai
sudo mkdir -p /var/www/prospectai && sudo chown prospectai: /var/www/prospectai
```

### 3. Kode dan build

Repository privat, jadi siapkan deploy key atau token untuk user `prospectai`.

```bash
sudo -iu prospectai
git clone https://github.com/rusadi-46/prospectai.git /var/www/prospectai
cd /var/www/prospectai
composer install --no-dev --optimize-autoloader
cp .env.example .env        # lalu isi sesuai bagian .env di atas
chmod 600 .env
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=ProspectAISettingsSeeder --force
php artisan db:seed --class=ServiceCatalogSeeder --force
npm ci
npm run build
php artisan optimize
```

> **Jangan** jalankan `php artisan db:seed` tanpa `--class`: seeder utama membuat akun contoh `test@example.com`.

Seeder hanya untuk instalasi pertama. Menjalankannya lagi dapat menimpa harga di katalog layanan yang sudah Anda ubah.

### 4. Akun pertama

```bash
php artisan tinker
```

```php
App\Models\User::forceCreate(['name' => 'Admin', 'email' => 'admin@contoh.com', 'password' => 'ganti-password-kuat', 'email_verified_at' => now()]);
```

Keluar dengan `exit`, lalu `exit` lagi untuk kembali ke user sudo.

### 5. PHP-FPM

Buat `/etc/php/8.3/fpm/pool.d/prospectai.conf`:

```ini
[prospectai]
user = prospectai
group = prospectai
listen = /run/php/prospectai.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 10
request_terminate_timeout = 200
env[HOME] = /home/prospectai
```

```bash
sudo systemctl restart php8.3-fpm
```

### 6. Nginx dan HTTPS

Buat `/etc/nginx/sites-available/prospectai`:

```nginx
server {
    listen 80;
    server_name contoh.com;
    root /var/www/prospectai/public;
    index index.php;
    client_max_body_size 20m;

    # Tutup pendaftaran publik (lihat "Keamanan"). Harus berada di atas blok PHP.
    location ~* ^/(index\.php/)?register/?$ { return 404; }

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ ^/index\.php(/|$) {
        include fastcgi_params;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/prospectai.sock;
        # Pembuatan proposal oleh AI berjalan di dalam request dan bisa memakan waktu lebih dari 1 menit.
        fastcgi_read_timeout 200;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/prospectai /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d contoh.com
```

Jika server berada di belakang load balancer atau proxy (misalnya Cloudflare), konfigurasikan trusted proxies di
`bootstrap/app.php`.

### 7. Queue worker dan scheduler

Buat `/etc/supervisor/conf.d/prospectai.conf`:

```ini
[program:prospectai-worker]
command=/usr/bin/php /var/www/prospectai/artisan queue:work --sleep=3 --max-time=3600
directory=/var/www/prospectai
user=prospectai
environment=HOME="/home/prospectai"
autostart=true
autorestart=true
stopwaitsecs=420
stdout_logfile=/var/www/prospectai/storage/logs/worker.log
redirect_stderr=true
```

```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo crontab -u prospectai -e
```

Isi crontab:

```cron
* * * * * cd /var/www/prospectai && /usr/bin/php artisan schedule:run >/dev/null 2>&1
```

Jika Anda mengisi `PROSPECTAI_QUEUE_*` atau `PROSPECTAI_*_QUEUE` dengan nama selain `default`, tambahkan nama itu ke
`queue:work --queue=...`.

### 8. Claude CLI (hanya bila `PROSPECTAI_CLAUDE_TRANSPORT=cli`)

Untuk server, transport `api` lebih mudah dirawat: login CLI punya masa berlaku dan kuotanya terbagi dengan pemakaian
Claude Code Anda. Periksa juga ketentuan Anthropic soal pemakaian langganan di aplikasi server.

1. Pasang Claude CLI sebagai user `prospectai` sesuai dokumentasi resmi.
2. `CLAUDE_CONFIG_DIR=/home/prospectai/.claude claude auth login`
3. Isi `.env`:

```ini
PROSPECTAI_CLAUDE_TRANSPORT=cli
PROSPECTAI_CLAUDE_CLI_BIN=/home/prospectai/.local/bin/claude
PROSPECTAI_CLAUDE_CLI_PROFILE=claude
PROSPECTAI_CLAUDE_CLI_HOME=/home/prospectai
```

4. `php artisan config:cache`, lalu `sudo supervisorctl restart prospectai-worker`.

## B. Shared hosting

Cek dulu ke penyedia hosting. Jika salah satu syarat wajib tidak ada, gunakan VPS.

| Syarat | Wajib? |
|---|---|
| PHP 8.3+ dengan `pdo_pgsql` | Ya |
| PostgreSQL (di cPanel atau layanan eksternal yang bisa diakses) | Ya |
| Cron tiap menit | Ya |
| Document root bisa diarahkan ke folder `public`, atau symlink | Ya |
| Akses SSH/Terminal | Sangat disarankan |
| Claude CLI (`proc_open`) | Tidak. Pakai `PROSPECTAI_CLAUDE_TRANSPORT=api` |

Batasan: host sering memutus request atau proses yang lama. Pembuatan proposal oleh AI dan job crawl/pencarian bisa
berjalan beberapa menit, jadi bisa gagal di paket yang batasnya ketat.

### 1. Build di komputer sendiri

Pakai clone terpisah, karena `--no-dev` menghapus paket development.

```bash
git clone https://github.com/rusadi-46/prospectai.git prospectai-release
cd prospectai-release
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate   # hanya untuk build lokal
npm ci && npm run build
zip -r ../prospectai.zip . -x ".git/*" "node_modules/*" ".env" "tests/*" "_archive/*" "storage/logs/*"
```

### 2. Unggah dan arahkan domain

1. Ekstrak zip ke luar folder publik, misalnya `/home/USER/prospectai`.
2. Arahkan document root domain ke `/home/USER/prospectai/public`.
3. Jika document root tidak bisa diubah, ganti `public_html` dengan symlink (cadangkan isinya dulu):

```bash
mv ~/public_html ~/public_html.bak
ln -s ~/prospectai/public ~/public_html
```

Folder aplikasi tidak boleh berada di dalam `public_html`; `.env` bisa terbaca dari web.

### 3. Konfigurasi

1. Buat database dan user PostgreSQL di panel hosting.
2. Buat `/home/USER/prospectai/.env` sesuai bagian [`.env`](#env), dengan `PROSPECTAI_CLAUDE_TRANSPORT=api`.
3. Pastikan `storage` dan `bootstrap/cache` bisa ditulis oleh PHP.
4. Lewat SSH/Terminal:

```bash
cd ~/prospectai
php -v                      # harus 8.3+; sebagian host memakai path lain, mis. /opt/cpanel/ea-php83/root/usr/bin/php
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=ProspectAISettingsSeeder --force
php artisan db:seed --class=ServiceCatalogSeeder --force
php artisan optimize
```

Lalu buat [akun pertama](#4-akun-pertama) dengan `php artisan tinker`.

Tanpa SSH, `migrate` dan pembuatan akun tidak bisa dijalankan dengan aman dari browser. Jalankan keduanya dari komputer
sendiri ke database hosting (jika koneksi jarak jauh diizinkan), memakai `APP_KEY` yang sama.

### 4. Tutup pendaftaran publik

Tambahkan di `public/.htaccess`, tepat di bawah `RewriteEngine On`:

```apache
RewriteRule ^(index\.php/)?register/?$ - [F,NC]
```

### 5. Cron

Sesuaikan path PHP:

```cron
* * * * * cd /home/USER/prospectai && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
* * * * * cd /home/USER/prospectai && flock -n storage/framework/queue.lock /usr/local/bin/php artisan queue:work --stop-when-empty --max-time=50 >/dev/null 2>&1
```

`flock` mencegah dua worker berjalan bersamaan. Jika host tidak menyediakannya, minta alternatif ke penyedia.

## Setelah terpasang

1. Buka `https://contoh.com/up`; harus berstatus sukses.
2. Login, buka **Integrasi** (`/settings/prospectai`), aktifkan AI (bawaan mati), dan atur batas token per 5 jam serta
   mingguan.
3. Jalankan `php artisan prospectai:claude-check` (memakai sedikit token).
4. Tambah satu lead dengan website, jalankan crawl, dan pastikan job selesai di halaman antrean.
5. Pastikan `https://contoh.com/register` ditolak.

## Update versi

VPS:

```bash
cd /var/www/prospectai
php artisan down
git pull --ff-only
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

Shared hosting: cadangkan database, ulangi build, unggah tanpa menimpa `.env` dan `storage`, tambahkan lagi baris
`.htaccess` di atas, lalu jalankan `migrate --force`, `optimize`, dan `queue:restart`.

## Keamanan

- **Pendaftaran akun terbuka secara bawaan** dan semua akun melihat data workspace yang sama. Aturan Nginx/Apache di atas
  menutupnya di tingkat server. Jangan menghapus `Features::registration()` begitu saja: halaman login masih memakai
  route `register`, sehingga build gagal.
- `APP_DEBUG=false`, HTTPS wajib, izin `.env` dibatasi.
- Database hanya menerima koneksi lokal atau jaringan privat.
- Cadangkan database (`pg_dump`), folder `storage/app` (lampiran proposal), dan `.env`; uji pemulihannya.

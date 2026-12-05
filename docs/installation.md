# Installing StockR on a server

This guide sets up StockR for a team on a Linux server. To try it on your own
machine first, follow [Try it locally](../README.md#try-it-locally) instead.

## 1. What you need

- PHP 8.4 or newer, run by PHP-FPM, with the `ctype`, `curl`, `dom`,
  `fileinfo`, `iconv`, `ldap`, `mbstring`, `openssl` and `pdo` extensions
  plus the PDO driver for your database (`pdo_mysql` or `pdo_sqlite`).
- A database: MySQL 8 or MariaDB (recommended), or SQLite for a small team.
- nginx, Caddy or Apache, with HTTPS. Phone camera scanning only works on
  HTTPS.
- Meilisearch, optional, for fast search across many items.
- A way to send mail (SMTP, Resend, Amazon SES or Postmark) for invites,
  password resets, out of stock alerts and daily summaries.

On Debian or Ubuntu with the [Ondřej Surý PHP packages](https://deb.sury.org):

```bash
sudo apt install php8.4-fpm php8.4-cli php8.4-curl php8.4-xml php8.4-mbstring \
  php8.4-ldap php8.4-mysql php8.4-sqlite3 unzip
```

## 2. Get the code

Choose one.

**A release archive (no Node.js or dev packages needed on the server).**
Download `stockr-vX.Y.Z.tar.gz` from the
[releases page](https://github.com/roduk/StockR/releases). It includes the
PHP dependencies and the built front-end assets.

```bash
sudo mkdir -p /var/www/stockr && cd /var/www/stockr
sudo tar -xzf ~/stockr-v1.0.0.tar.gz --strip-components=1
```

**From git.** You build the assets yourself, so the server needs Composer and
Node.js 20.19 or newer.

```bash
git clone --branch v1.0.0 https://github.com/roduk/StockR.git /var/www/stockr
cd /var/www/stockr
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

## 3. Configure

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env`. At minimum:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://stock.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=stockr
DB_USERNAME=stockr
DB_PASSWORD=

MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS="stockr@example.com"

STOCKR_SITE_NAME="Main site"
STOCKR_ADMIN_NAME="Your Name"
STOCKR_ADMIN_EMAIL=you@example.com
```

Every setting is described in [configuration.md](configuration.md).

## 4. Create the database

```bash
php artisan migrate --seed --force
php artisan storage:link
php artisan optimize
```

`migrate --seed` creates one site and one admin and nothing else. If
`STOCKR_ADMIN_PASSWORD` is empty, a password is generated and printed once;
the admin must choose a new one at first sign-in. Running the seeder again
does nothing once a user exists.

Item photos can be up to 8 MB, so set PHP's `upload_max_filesize` and
`post_max_size` to at least 12M (the PHP default is 2M).

## 5. File permissions

The web server user needs to write to `storage/` and `bootstrap/cache/`:

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
```

## 6. Web server

Point the document root at `public/`. Never serve the project root.

**Caddy**

```caddy
stock.example.com {
    root * /var/www/stockr/public
    encode zstd gzip
    php_fastcgi unix//run/php/php8.4-fpm.sock
    file_server
}
```

**nginx**

```nginx
server {
    listen 443 ssl http2;
    server_name stock.example.com;
    root /var/www/stockr/public;
    index index.php;

    # ssl_certificate and ssl_certificate_key here

    client_max_body_size 20M;   # photos up to 8 MB, CSV imports up to 5 MB

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
```

Apache works with the `.htaccess` file in `public/` and `mod_rewrite` on.

## 7. Scheduler

Daily summaries are sent by Laravel's scheduler. Add one cron line for the web
server user:

```cron
* * * * * cd /var/www/stockr && php artisan schedule:run >> /dev/null 2>&1
```

To send one site's summary straight away: `php artisan stockr:digest --site=1`.

## 8. Search

For a few hundred items, searching the database is fine:

```dotenv
SCOUT_DRIVER=collection
```

For more, run [Meilisearch](https://www.meilisearch.com/docs/learn/self_hosted/install_meilisearch_locally)
and set:

```dotenv
SCOUT_DRIVER=meilisearch
SCOUT_PREFIX=stockr_
MEILISEARCH_HOST=http://127.0.0.1:7700
MEILISEARCH_KEY=your-master-or-admin-key
```

Then build the index:

```bash
php artisan scout:sync-index-settings
php artisan scout:import "App\Models\Item"
```

If Meilisearch goes down, StockR falls back to a slower database search and
saving still works. Run `scout:import` again once it is back, and after
renaming item types or manufacturers in bulk.

## 9. Sign in

Open `APP_URL`, sign in as the first admin, then:

1. **Locations**: add rooms, shelves and containers to your site, and any other sites.
2. **Types and fields**: set up item types and the fields each one needs.
3. **Users**: invite your team and choose their role and sites.
4. **Settings**: review the defaults.

## Backups

Back up two things:

- the database (`mysqldump`, or copy the SQLite file while the app is in
  maintenance mode)
- `storage/app/public`, which holds item photos

`.env` holds `APP_KEY`. Keep a copy somewhere safe: without it, two-factor
secrets in the database can't be read.

## Upgrading

```bash
php artisan down
# replace the code: extract the new archive, or git fetch --tags && git checkout vX.Y.Z
composer install --no-dev --optimize-autoloader   # git installs only
npm ci && npm run build                           # git installs only
php artisan migrate --force
php artisan optimize
php artisan up
```

Read the [changelog](../CHANGELOG.md) before upgrading, and back up first.

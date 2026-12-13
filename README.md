<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/brand/stockr-lockup-dark.svg">
    <img src="public/brand/stockr-lockup-light.svg" alt="StockR" width="260">
  </picture>
</p>

<p align="center">
  Self-hosted stock control for datacentre spares.<br>
  Know what is in stock, where it sits, and who moved it last.
</p>

<p align="center">
  <a href="https://github.com/roduk/StockR/actions/workflows/tests.yml"><img src="https://github.com/roduk/StockR/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="https://github.com/roduk/StockR/releases/latest"><img src="https://img.shields.io/github/v/release/roduk/StockR?sort=semver" alt="Latest release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/licence-AGPL--3.0-blue" alt="Licence: AGPL-3.0"></a>
  <img src="https://img.shields.io/badge/PHP-8.4%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.4+">
  <img src="https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white" alt="Laravel 13">
  <img src="https://img.shields.io/badge/Livewire-4-fb70a9?logo=livewire&logoColor=white" alt="Livewire 4">
</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/dashboard-dark.png">
    <img src="docs/screenshots/dashboard.png" alt="The StockR dashboard: in stock, low stock and out of stock counts, items that need attention and recent movements" width="900">
  </picture>
</p>

---

StockR keeps count of the spare parts a datacentre team holds: drives, memory,
power supplies, rail kits, cables and optics. Every screen leads with what is
in stock. Every change is booked against a person, so the history always says
who took what and why.

It was built for teams running several sites, rooms and vans, who scan a
barcode at the shelf and need the count to be right the next time someone
looks.

## Contents

- [Features](#features)
- [Screenshots](#screenshots)
- [Requirements](#requirements)
- [Try it locally](#try-it-locally)
- [Install on a server](#install-on-a-server)
- [Configuration](#configuration)
- [Upgrading](#upgrading)
- [Development](#development)
- [Contributing](#contributing)
- [Security](#security)
- [Licence](#licence)

## Features

**Stock**
- Check in, check out and move stock between sites, rooms, shelves and containers.
- Reserve stock for a job with a note: it stays in stock but cannot be checked out until the reservation is removed.
- Stock checks: count a shelf, and StockR books the differences.
- Low stock levels per item, a Low stock page, out of stock emails and a daily summary per site.
- A full movement log with references, reasons and CSV export. Admins can undo a movement.

**Items**
- Item types with custom fields, modelled on HaloPSA: a shared field library, per-type field lists, reusable field groups and show-when rules.
- Manufacturers, photos (paste straight from the clipboard), generated SKUs, duplicate an item, CSV import and export.
- Tags on items, each with a colour and an optional icon, to show and filter by.
- Printable Code 128 labels for items, shelves and containers.

**Cables and optics**
- Cables counted per shelf by kind, length, colour and connector.
- Optics tracked one by one by serial, with scan-to-add, scan-to-remove and shelf stock checks.

**Scanning**
- Phone camera scanning in the browser, including iPhone Safari and Firefox (ZXing in WebAssembly, served locally).
- USB and Bluetooth handheld scanners work in every scan box.
- Barcodes can be switched off entirely for teams that don't use them.

**People and access**
- Invite-only accounts with three roles: admin, stock manager and staff, each limited to the sites they work at.
- Local passwords with two-factor sign-in, or LDAP / Active Directory sign-in.
- Names are kept on every record, so history stays readable after someone leaves.

**Everyday use**
- Light and dark themes, a responsive layout for phones, and Ctrl+Enter to save.
- Unsaved work on long forms is kept in the browser and restored after a refresh.
- Fast search through Meilisearch, or straight from the database on small installs.
- A JSON API for other systems, with keys and per-key permissions managed by admins ([API docs](docs/api.md)).

## Screenshots

| | |
| --- | --- |
| ![Items list](docs/screenshots/items.png) **Items**: search and filter by type, maker and stock | ![Item page](docs/screenshots/item.png) **An item**: stock at every place, history and details |
| ![Check in](docs/screenshots/check-in.png) **Check in**: scan or search, then choose where it goes | ![Stock check](docs/screenshots/stock-check.png) **Stock check**: count one shelf at a time |
| ![Cables](docs/screenshots/cable-kind.png) **Cables**: counts per shelf by length, colour and connector | ![Optics](docs/screenshots/optic-type.png) **Optics**: every optic by serial |
| ![Locations](docs/screenshots/locations.png) **Locations**: sites, rooms, shelves and containers | ![Item types](docs/screenshots/item-types.png) **Types and fields**: custom fields per item type |

<p align="center">
  <img src="docs/screenshots/mobile-dashboard.png" alt="Dashboard on a phone" width="260">
  &nbsp;&nbsp;
  <img src="docs/screenshots/mobile-item.png" alt="An item on a phone" width="260">
</p>

## Requirements

| | Version | Notes |
| --- | --- | --- |
| PHP | 8.4 or newer | with `ctype`, `curl`, `dom`, `fileinfo`, `iconv`, `ldap`, `mbstring`, `openssl`, `pdo` and the PDO driver for your database |
| Composer | 2 | |
| Node.js | 20.19 or newer | only to build the front-end assets |
| Database | MySQL 8 or MariaDB, or SQLite | the test suite runs on SQLite, production installs run on MySQL |
| Meilisearch | 1.x, optional | for fast search; without it StockR searches the database |
| Web server | nginx, Caddy or Apache | pointing at `public/` |

The camera scanner needs the site to be served over HTTPS (or opened on
`localhost`). Handheld scanners and typed codes work over plain HTTP.

## Try it locally

This runs StockR on your machine with SQLite and sample data. It takes a few
minutes.

```bash
git clone https://github.com/roduk/StockR.git
cd StockR
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Open `.env` and set:

```dotenv
DB_CONNECTION=sqlite
SCOUT_DRIVER=collection
STOCKR_ADMIN_NAME="Your Name"
STOCKR_ADMIN_EMAIL=you@example.com
```

Then create the database, add the sample data and start the app:

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder
php artisan storage:link
npm run build
php artisan serve
```

Open <http://localhost:8000> and sign in with the email you set. A password is
generated and printed once by `migrate --seed`, and you are asked to choose a
new one at first sign-in.

The sample data adds four sites, item types with custom fields, parts,
cables, optics and 45 days of movements. Leave out the `DemoSeeder` line for
an empty install with one site and one admin.

## Install on a server

The short version:

```bash
git clone --branch v1.0.0 https://github.com/roduk/StockR.git stockr
cd stockr
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env        # then edit it: APP_URL, database, mail, first admin
php artisan key:generate
php artisan migrate --seed --force
php artisan storage:link
php artisan optimize
```

Then point your web server at `public/`, add the scheduler to cron, and set up
search. Each release also has a ready-built archive on the
[releases page](https://github.com/roduk/StockR/releases) with the PHP
dependencies and front-end assets included, so the server needs neither
Composer's dev packages nor Node.js.

The full guide, with nginx and Caddy examples, file permissions, cron,
Meilisearch and backups, is in **[docs/installation.md](docs/installation.md)**.

## Configuration

Everything server-side is set in `.env`. The settings people change most:

| Setting | What it does |
| --- | --- |
| `STOCKR_SITE_NAME` | Name of the first site, created by `migrate --seed` |
| `STOCKR_ADMIN_NAME`, `STOCKR_ADMIN_EMAIL`, `STOCKR_ADMIN_PASSWORD` | The first admin. Leave the password empty to have one generated |
| `STOCKR_SKU_PREFIX` | Prefix for generated SKUs, default `STKR-` |
| `STOCKR_BARCODES` | `false` hides barcodes, scan boxes and the camera scanner everywhere |
| `STOCKR_AUTH` | `local` for StockR's own passwords, `ldap` for directory sign-in |
| `SCOUT_DRIVER` | `meilisearch` for the search index, `collection` to search the database |
| `MAIL_MAILER` | How invites, password resets, alerts and summaries are sent |

Admins change the rest (required references, page size, email footer, invite
expiry and more) in the app at **Settings**.

The full list, including LDAP and mail, is in
**[docs/configuration.md](docs/configuration.md)**.

## Upgrading

Read the [changelog](CHANGELOG.md) first, then:

```bash
php artisan down
git fetch --tags && git checkout v1.x.y
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan up
```

Back up the database before every upgrade. StockR follows
[Semantic Versioning](https://semver.org): a new major version may need
manual steps, which the changelog lists.

## Development

```bash
composer install && npm install
npm run dev              # Vite with hot reload
php artisan serve
php artisan test         # feature and unit tests, in-memory SQLite
vendor/bin/pint          # PHP code style
```

Built with [Laravel](https://laravel.com) 13, [Livewire](https://livewire.laravel.com) 4,
[Laravel Fortify](https://github.com/laravel/fortify),
[Laravel Scout](https://laravel.com/docs/scout) with
[Meilisearch](https://www.meilisearch.com),
[LdapRecord](https://ldaprecord.com) and plain SCSS bundled by
[Vite](https://vite.dev). No CSS framework.

Mail goes to the log in development. Signed in, local-only previews of every
email are at `/dev/mail/invite`, `/dev/mail/password-reset`,
`/dev/mail/out-of-stock` and `/dev/mail/daily-digest`.

## Contributing

Bug reports, fixes and ideas are welcome. Read
[CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request. It covers
the code conventions, the tests and the contributor licence terms.

StockR deliberately stays small: it leads with what is in stock and has no
purchasing, ordering or cost features. Open an issue to talk about a new
feature before building it.

## Security

Please don't report security problems in public issues. Email
**security@rod.ac** instead. See [SECURITY.md](SECURITY.md) for what to
include and what happens next.

## Licence

StockR is free software under the
[GNU Affero General Public License v3.0](LICENSE). You can use it, change it
and run it for your own organisation at no cost, businesses included. If you
change it and let other people use it over a network, or distribute it, you
must publish your source code under the same licence.

If you want to bundle StockR into a closed-source product, or sell or host it
without publishing your changes, you need a commercial licence. See
[LICENSING.md](LICENSING.md) or email **licensing@rod.ac**.

Copyright © 2026 Rod Lucas.

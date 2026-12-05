# Configuring StockR

StockR has two kinds of settings:

- **Server settings** live in `.env` and need server access to change. After
  editing `.env` on a server, run `php artisan optimize` (or
  `php artisan config:clear`) so the new values are picked up.
- **App settings** are changed by admins in the app at **Settings**.

## Server settings (`.env`)

The standard Laravel settings (`APP_*`, `DB_*`, `MAIL_*`, `SESSION_*`,
`CACHE_*`) work as described in the
[Laravel documentation](https://laravel.com/docs/configuration). The settings
below are the ones specific to StockR.

### First site and admin

Used once, by `php artisan migrate --seed`.

| Setting | Default | |
| --- | --- | --- |
| `STOCKR_SITE_NAME` | `Main site` | Name of the first site |
| `STOCKR_ADMIN_NAME` | `Administrator` | Name of the first admin |
| `STOCKR_ADMIN_EMAIL` | | Email of the first admin. In LDAP mode, the directory account with this email |
| `STOCKR_ADMIN_PASSWORD` | | Leave empty to have one generated and printed once. The admin must change it at first sign-in |

### Items and barcodes

| Setting | Default | |
| --- | --- | --- |
| `STOCKR_SKU_PREFIX` | `STKR-` | Prefix for generated SKUs (`STKR-00001`). Admins can override it in Settings |
| `STOCKR_BARCODES` | `true` | `false` turns off barcodes everywhere: the Scan button and camera scanner, scan boxes, barcode fields and the barcodes on printed labels |

### Search

| Setting | Default | |
| --- | --- | --- |
| `SCOUT_DRIVER` | `collection` | `meilisearch` for the search index, `collection` to search the database directly |
| `SCOUT_PREFIX` | | Index name prefix, for example `stockr_` |
| `MEILISEARCH_HOST` | `http://localhost:7700` | |
| `MEILISEARCH_KEY` | | Master or admin key |

After pointing StockR at a new or empty Meilisearch, run
`php artisan scout:sync-index-settings` and
`php artisan scout:import "App\Models\Item"`.

### Mail

Invites, password resets, out of stock alerts and daily summaries are sent by
email. Set `MAIL_MAILER` to `smtp`, `resend`, `ses` or `postmark` and fill in
that mailer's settings. `log` writes emails to `storage/logs` instead, which
suits development.

| Setting | |
| --- | --- |
| `MAIL_FROM_ADDRESS` | Sender address |
| `MAIL_FROM_NAME` | Sender name. Admins can override it in Settings |
| `RESEND_API_KEY` | Only for `MAIL_MAILER=resend` |

### Sign-in: local or LDAP

| Setting | Default | |
| --- | --- | --- |
| `STOCKR_AUTH` | `local` | `local`: StockR's own accounts, with two-factor sign-in. `ldap`: people sign in with their directory account |

With `STOCKR_AUTH=ldap`, roles and site access stay in StockR, and only the
password check moves to the directory. People sign in with their directory
username or email. There is no password reset or change in StockR.

| Setting | Default | |
| --- | --- | --- |
| `LDAP_HOST` | `127.0.0.1` | Directory server |
| `LDAP_PORT` | `389` | `636` for LDAPS |
| `LDAP_BASE_DN` | | Where people are searched for, for example `dc=example,dc=com` |
| `LDAP_USERNAME`, `LDAP_PASSWORD` | | A read-only service account |
| `LDAP_STARTTLS` | `false` | Upgrade the connection with StartTLS |
| `LDAP_TLS` | `false` | Connect with LDAPS |
| `LDAP_LOGIN_ATTRIBUTE` | `uid` | `uid` on OpenLDAP, `sAMAccountName` on Active Directory |
| `LDAP_EMAIL_ATTRIBUTE` | `mail` | Matches a directory account to a StockR account |
| `LDAP_NAME_ATTRIBUTE` | `cn` | The display name, refreshed at each sign-in |
| `LDAP_USER_FILTER` | | Limit sign-in to a group, for example `(memberOf=cn=stockr,ou=groups,dc=example,dc=com)` |
| `LDAP_AUTO_CREATE` | `false` | Create an account for anyone in the directory on first sign-in |
| `LDAP_DEFAULT_ROLE` | `staff` | Role for accounts created that way. They have no sites until an admin adds some |
| `LDAP_TIMEOUT` | `5` | Seconds |

Who can sign in, in LDAP mode:

1. Someone whose directory email matches an existing StockR account.
2. Someone with an open invite for that email. Signing in creates the account
   with the invite's role and sites.
3. Anyone else, only when `LDAP_AUTO_CREATE=true`.

Run `php artisan config:clear` after switching `STOCKR_AUTH` on a server.

### API

The JSON API is off until a key is set. See [api.md](api.md).

| Setting | |
| --- | --- |
| `STOCKR_MAINTAINDC_KEY` | A long random key, sent by the other system as a bearer token. Generate one with `openssl rand -hex 32` |
| `STOCKR_MAINTAINDC_USER` | Email of an active StockR user. Stock changes made through the API are recorded under this person |

## App settings (Settings page)

Admins edit these at **Settings**. Server settings such as `STOCKR_AUTH` and
`STOCKR_BARCODES` are shown there too, read-only.

| Setting | Default | |
| --- | --- | --- |
| Move needs a ticket / a reason | on | Required fields on the Move stock dialog |
| Check in / check out needs a reference | off | |
| SKU prefix | `STOCKR_SKU_PREFIX` | Only affects items created afterwards |
| Default low stock level | 0 | For new items |
| Rows per page | 25 | Items and Movement Log |
| Keep unsaved work for | 14 days | Drafts kept in the browser |
| Email sender name, reply-to, footer | app name, none, none | Every email |
| Out of stock alerts, daily summaries | on | |
| Invite links last | 7 days | |

## Roles

| Role | Can |
| --- | --- |
| Admin | Everything, including users, sites, locations, alert rules, Settings and undoing movements |
| Stock manager | Item types, custom fields, manufacturers and the cable and optic lists, plus everything staff can do |
| Staff | Check stock in and out, move stock, run stock checks, create, edit and duplicate items, add cables and optics |

Each person works at the sites they are given, or at every site when "All sites" is ticked on their account.

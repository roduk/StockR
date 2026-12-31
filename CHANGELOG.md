# Changelog

All notable changes to StockR are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and StockR uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html):

- **Major** (2.0.0): changes that need manual steps when upgrading, or that
  remove or change something people rely on, including the API.
- **Minor** (1.1.0): new features, and database migrations that run on their
  own.
- **Patch** (1.0.1): bug and security fixes only.

## [Unreleased]

## [1.3.2] - 2026-12-31

### Fixed
- `GET /api/v1/status` now gives `latestMovementId` to keys that may read
  movements. It was always null.

## [1.3.1] - 2026-12-30

### Security
- Updated ws, used only by a development tool, to 8.23.4 for two denial of
  service advisories. The release archives do not include it.

## [1.3.0] - 2026-12-30

Upgrade soon: this release fixes security problems, including a critical one
in Livewire. No manual steps beyond the usual upgrade.

### Security
- Updated Livewire to 4.4.14, which fixes a critical remote code execution
  problem in paginated screens.
- Updated Symfony, Guzzle, league/commonmark, Carbon, Nette,
  egulias/email-validator, pki-framework and es-toolkit to versions without
  known vulnerabilities.
- CSV exports no longer let an item name, note or other text run as a formula
  when the file is opened in a spreadsheet. Such cells get a leading
  apostrophe, which importing takes off again.
- Two-factor recovery codes can no longer be shown from a signed-in session
  without the password check.
- Changing or resetting a password now signs that account out on every other
  device.
- Sign-in attempts are also limited per account, so forging the client
  address cannot get round the limit.

## [1.2.0] - 2026-12-13

### Added
- A general API at `/api/v1`. Admins make API keys on the new API keys page
  and allow or deny each permission per key (sites, reading and changing
  items, reading the Movement Log, checking stock in and out). A key is shown
  once when it is made; StockR keeps only a hash.
- `GET /api/v1/status` reports the key's name and permissions, and
  `GET /api/v1/items/{id}` reads one item.
- Tags on items. Admins and stock managers keep the list at Setup › Tags,
  each with a colour and an optional icon. Items pick tags on their form,
  show them on their page and in the Items list, and the list filters by
  tag. Duplicating an item copies its tags. `STOCKR_TAGS=false` turns tags
  off everywhere.
- Stock reservations. Anyone who moves stock can reserve some of an item at
  a site from the item page, with an optional note, and remove the
  reservation later. Reserved stock stays in stock but cannot be checked out
  or moved to another site; the item page, Items list and Check out show how
  many are reserved and free.
- The API reads, makes and removes reservations (`GET`, `POST` and
  `DELETE /api/v1/reservations`) with the new `reservations:read` and
  `reservations:write` key permissions, and each item's stock per site now
  includes `reserved` and `free`.
- The API includes each item's tags, sets them with `tags` on
  `POST /api/v1/items` and `PATCH /api/v1/items/{id}`, and lists them at
  `GET /api/v1/tags`.

### Removed
- The MaintainDC link: the `/api/maintaindc/v1` routes and the
  `STOCKR_MAINTAINDC_KEY` and `STOCKR_MAINTAINDC_USER` settings. Systems that
  used it need a key from the API keys page and the `/api/v1` address. Sites
  and their places moved from `/status` to `GET /api/v1/sites`, and stock
  changes made through the API are logged under the key's name, not a user.

## [1.1.1] - 2026-12-13

### Fixed
- Resized columns snapped back when the mouse was let go in the Recent
  movements table on item pages and the Recent changes table on the cable
  and optic pages; their widths are now kept like every other table's. If
  the browser refuses to store widths, they are kept until the page is left.

## [1.1.0] - 2026-12-11

### Added
- Table columns can be resized by dragging the edge of their header, and
  each browser remembers the widths. Double-click the edge to reset one.
- Text cut short in a table shows in full when you hover over it.

### Changed
- Tables too narrow for their columns, on phones and tablets, show each
  row as a card with labelled values instead of scrolling sideways.
- The Ctrl+Enter hint is now a small key cap on a dialog's main button
  (⌘↵ on a Mac) instead of text beside it, and pages no longer show it. The
  shortcut still works everywhere.

## [1.0.1] - 2026-12-11

### Added
- The Settings page shows which StockR version is running.

### Fixed
- The Stock locations table on item and optic pages is more compact and
  consistent, and fits narrow screens: site and place names wrap instead of
  being cut off, and the Move buttons are no longer clipped.

### Security
- Update Laravel to 13.46.0 for four framework advisories: memory
  exhaustion in validation messages, URL and HTML injection through a
  trusted proxy's `X-Forwarded-Prefix` header (including password-reset
  links), and an open redirect bypass.

## [1.0.0] - 2026-12-05

The first public release.

### Stock
- Check in, check out and move stock between sites, rooms, shelves and
  containers, with a place picker and "put every line on".
- Stock checks one shelf at a time, booking the differences.
- Low stock levels, a Low stock page, out of stock emails and a daily
  summary per site.
- Movement Log with filters, CSV export and undo for admins.

### Items
- Item types with a custom field library, per-type field lists, field
  groups and show-when rules.
- Manufacturers, photos (including paste from the clipboard), generated
  SKUs, duplicate, CSV import and export.
- Printable Code 128 labels for items, shelves and containers.

### Cables and optics
- Cables counted per shelf by kind, length, colour and connector.
- Optics tracked by serial, with add, remove, move and shelf stock checks.
- Editable lists for cable kinds, connectors, colours, form factors, speeds
  and reaches.

### Scanning
- Camera scanning in the browser on every page, with a WebAssembly fallback
  for browsers without `BarcodeDetector`.
- `STOCKR_BARCODES=false` turns barcodes off everywhere.

### People and access
- Invite-only accounts with admin, stock manager and staff roles, limited
  by site.
- Two-factor sign-in, or LDAP / Active Directory sign-in.
- Names are kept on every record after a user is deleted.

### Other
- Light and dark themes and a responsive layout for phones.
- Unsaved work on long forms is kept in the browser.
- Search through Meilisearch, with a database fallback.
- App-wide settings page for admins.
- JSON API for syncing items and stock with another system
  ([docs/api.md](https://github.com/roduk/StockR/blob/main/docs/api.md)).

[Unreleased]: https://github.com/roduk/StockR/compare/v1.3.2...HEAD
[1.3.2]: https://github.com/roduk/StockR/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/roduk/StockR/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/roduk/StockR/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/roduk/StockR/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/roduk/StockR/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/roduk/StockR/compare/v1.0.1...v1.1.0
[1.0.1]: https://github.com/roduk/StockR/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/roduk/StockR/releases/tag/v1.0.0

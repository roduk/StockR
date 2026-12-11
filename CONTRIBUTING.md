# Contributing to StockR

Thanks for helping. This page covers how to report problems, suggest
changes and send code.

## Before you start

- **Security problems** go to security@rod.ac, never to a public issue. See
  [SECURITY.md](SECURITY.md).
- **Bugs**: search the [issues](https://github.com/roduk/StockR/issues)
  first, then open one with the bug report form.
- **New features**: open an issue to talk it through before writing code.
  StockR deliberately stays small. It leads with what is in stock, uses plain
  wording, and has no purchasing, ordering or cost features. A feature that
  adds steps to everyday work is likely to be turned down, however well it is
  built.

## Setting up

```bash
git clone https://github.com/roduk/StockR.git
cd StockR
composer install && npm install
cp .env.example .env && php artisan key:generate
```

Set `DB_CONNECTION=sqlite` and `SCOUT_DRIVER=collection` in `.env`, then:

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder
npm run dev
php artisan serve
```

## Before opening a pull request

```bash
php artisan test        # must pass
vendor/bin/pint         # fixes PHP code style
npm run build           # must build without errors
```

Add or update tests for what you change. Check UI changes in a browser, in
both the light and the dark theme and on a phone-sized screen: Livewire tests
alone miss some front-end problems.

## Code conventions

**Stock counts**
- Every change to an in-stock count goes through `App\Services\StockLedger`
  (items) or `App\Services\NetworkLedger` (cables and optics). Never write
  `on_hand` anywhere else.
- A row that records a person also stores their name (`KeepsActorName`). Show
  `actorName()` or `actorShortName()`, never `->user->name`, because the user
  may have been deleted.

**Livewire**
- Livewire 4 reserves some names on `$wire`, so no component method or
  property may be called `commit`, `upload`, `removeUpload`, `cancelUpload`,
  `uploadMultiple`, `set`, `get`, `call`, `refs`, `watch`, `dispatch`,
  `entangle`, `errors`, `el`, `id`, `js`, `hook`, `effect`, `dirty`,
  `island` or `on`. A method called `commit` silently never runs.
- After changing data a `#[Computed]` property reads, `unset()` it.
- Failures are never silent: use `ReportsFailures` and show problems with
  `$this->toast($message, 'error')`.
- Every data view has empty, loading and error states.

**Styles**
- Plain SCSS in `resources/scss`, in two files: `app.scss` (the signed-in app,
  in numbered sections listed at the top) and `auth.scss` (sign-in screens).
  Add rules to the section they belong to. No Tailwind, no `<style>` blocks.
- Class names contain no `--` and no `_`. Use single-hyphen names that carry
  their component's prefix (`.button-primary`, `.stock-fill-low`), and put
  state on ARIA or data attributes. `tests/Unit/ClassNamingTest.php` checks
  this.
- Colours come from the tokens in section 2 of `app.scss`. A new colour needs
  a light value (`:root`) and a dark value (`:root[data-theme="dark"]`).

**Words**
- The interface calls stock "items", never "parts".
- Plain wording, no em dashes, no placeholder text in fields, no invented
  numbers.
- The default seed creates one admin and one site. Sample data belongs only in
  `DemoSeeder`.

## Pull requests

- Keep each pull request to one change, with a short description of what and
  why. Link the issue it closes.
- Add a line under `## [Unreleased]` in [CHANGELOG.md](CHANGELOG.md).
- Database changes are new migrations. Never edit a migration that has been
  released.

Maintainers publish releases as described in
[docs/releasing.md](docs/releasing.md).

## Licence of contributions

StockR is offered under the AGPL-3.0 and under a commercial licence (see
[LICENSING.md](LICENSING.md)). For that to keep working, every contribution
needs to be usable under both.

By submitting a contribution (code, documentation or anything else) to this
repository, you confirm that:

1. You wrote it, or otherwise have the right to submit it.
2. You keep the copyright in your contribution, and you grant Rod Lucas, the
   StockR maintainer, a perpetual, worldwide, non-exclusive, royalty-free,
   irrevocable licence to use, copy, change, distribute and sublicense it,
   under the AGPL-3.0 and under any other licence, including commercial
   licences.
3. Your contribution is also made available to everyone under the AGPL-3.0.

Sign off each commit to confirm this (`git commit -s`), which adds a
`Signed-off-by:` line with your name and email.

## Code of conduct

Everyone taking part is expected to follow the
[code of conduct](CODE_OF_CONDUCT.md).

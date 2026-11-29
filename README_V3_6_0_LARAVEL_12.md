# ISO Admin Command Framework v3.6.0

## Laravel 12 upgrade

The site moves from Laravel 11 (no longer getting security fixes) to **Laravel 12.74.0**. The app's behaviour doesn't change.

## Why

v3.5.1 left 5 security advisories in Laravel 11, which are only fixed in Laravel 12.60 and later. The most serious was a high-rated line-break injection through the `email` validation rule. With Laravel 12, `composer audit` reports **no advisories at all**.

## What changed

- `composer.json`: `laravel/framework` ^12.0, `laravel/tinker` ^2.10.1. For development only: `nunomaduro/collision` ^8.6, `laravel/sail` ^1.41, `laravel/pail` ^1.2.2, `phpunit/phpunit` ^11.5.3.
- Each item in the official upgrade guide was checked against this code:
  - **Carbon 3:** already in use.
  - **`Schema::getTables()` lists every database on MySQL:** the app doesn't use it. The pre-update backup and restore use `SHOW FULL TABLES` on the site's own database. Two tests now ask for the site's own database only.
  - **The `image` rule no longer accepts SVG:** photos and the letterhead already only allow JPG, PNG and WebP.
  - **UUIDv7, nested request merging, concurrency, container defaults, route precedence, the token repository:** none of these are used, and there are no duplicate route names.
  - **The local disk defaults to `storage/app/private`:** it was already set that way.
- **Test safety fix:**
  - **The problem:** if a test failed before switching to its temporary folder (for example while the database was down), its clean-up deleted the real `storage/` folder of the checkout. It never affected the live site, but it could wipe a developer's or CI runner's storage.
  - **The fix:** tests now use `Tests\Support\UsesTemporaryStorage`, which only ever deletes the temporary folder it created. This was proven by running the suite against an unreachable database.

## Update

Install v3.6.0 from System Settings → Updates. There are no manual steps. There are no database changes, so **switching back** to v3.5.1 from the Updates page ("code only") is safe if anything looks wrong.

## Database, permission and settings changes

None.

## Checked

- `composer audit`: no advisories.
- Full test suite on SQLite (107 passed, 2 MySQL-only tests skipped) and MariaDB (109 passed), with no deprecation warnings.
- **A real update, end to end:**
  - **Old site:** the v3.5.1 release zip was installed with the setup script's first-install path on a fresh MySQL database, behind the real front door.
  - **Data:** a client, site, plant, asset, sample point and oil reading were added through the pages.
  - **Update:** the v3.6.0 release zip was installed through **System Settings → Updates**, from a local stand-in for the GitHub releases API. The Update Manager downloaded and verified it, took a database backup, switched, ran migrations and the health check, and reported "now running v3.6.0".
  - **After the update:** every page tested opened, the data was intact, and approving the reading made a real PDF on Laravel 12.
  - **Rollback:** a code-only switch back to v3.5.1 worked with the data intact. Both the update and the rollback were backed up and recorded in the update history, and nothing was logged as an error.
- Both release zips were built with `scripts/build-release.sh`: v3.6.0 is 42.9 MB.

## Changed files

- `composer.json`, `composer.lock`
- `tests/Support/UsesTemporaryStorage.php` (new); `tests/Feature/*` (temporary storage; table listings)
- `VERSION`, `CHANGELOG.md`, `ROADMAP.md`, `CLAUDE.md`

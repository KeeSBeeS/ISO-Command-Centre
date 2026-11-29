# ISO Admin Command Framework v3.5.1

## Dependency security updates

This release updates the code libraries the site is built on, to pick up their security fixes. The app's behaviour doesn't change.

## What changed

All libraries were updated to their newest versions within the existing version rules: minor and patch releases only, nothing removed. The main ones:

| Library | Before | After |
|---|---|---|
| Laravel framework | 11.54.0 | 11.57.2 |
| Guzzle (HTTP client) | 7.10.5 | 7.17.0 |
| Guzzle PSR-7 | 2.10.4 | 2.13.6 |
| league/commonmark | 2.8.2 | 2.10.10 |
| Symfony components | 7.4.8 – 7.4.13 | 7.4.17 – 7.4.25 |
| Monolog, Carbon, Flysystem, and others | | newest patch or minor versions |

`composer audit` results:
- **Before:** 46 advisories in 11 packages, including one critical and several high.
- **After:** 5 advisories, all in Laravel 11 itself. They're only fixed in Laravel 12.60 and later:
  - **high**: line-break injection through the `email` validation rule;
  - **medium**: temporary signed URL path confusion;
  - **low**: XSS on the debug error page (the live site runs with debug off);
  - **low**: concurrency process output injection (not used by this site);
  - one unrated duplicate of the `email` rule issue.

Laravel 11 no longer receives security fixes. A **Laravel 12 upgrade** is on the roadmap as the next maintenance release.

**Also fixed:** Oil settings no longer shows a broken image if the letterhead file is missing.

## Update

Install v3.5.1 from System Settings → Updates. There are no manual steps.

## Database, permission and settings changes

None.

## Checked

- Full test suite on SQLite (107 passed, 2 MySQL-only tests skipped) and MariaDB (109 passed). That covers every page, a fresh install, the Update Manager with backup and restore, the access rules, clients, assets and oil analysis, including a real PDF report.
- A browser pass over the main pages at phone and PC width (dashboard, employees, clients, plant, asset, oil reading, trends, oil overview and settings, updates, permissions, attendance, vehicles, leave): no errors and no sideways scrolling. A report PDF was made again and downloaded.
- The release zip was built. It contains Laravel 11.57.2 and the updated libraries, at 42 MB.

## Changed files

- `composer.lock`
- `app/Http/Controllers/OilSettingsController.php` (missing-letterhead guard)
- `VERSION`, `CHANGELOG.md`, `ROADMAP.md`

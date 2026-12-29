# Changelog

## v3.6.1

Privacy and security. See `README_V3_6_1_PRIVACY_SECURITY.md`.

- People only see their own attendance (pages, dashboard, calendar). Seeing everyone needs the new `attendance.view_all` permission: System Administrator, Directors and Managers.
- Only the System Administrator can open medical documents, sick notes and warnings (new `employee_documents.view_sensitive` permission).
- New employee and vehicle document uploads are encrypted on disk. Existing files still open.
- Attendance emails are only deleted once every row was imported. The others stay in the mailbox and are listed under Import History.
- Fixed: attendance links from the calendar and the employee page could open another person's records.
- Fixed: the dashboard linked to pages the person may not open.
- Library security updates (Laravel 12.78.0). `composer audit` reports no advisories.

## v3.6.0

Laravel 12 upgrade. See `README_V3_6_0_LARAVEL_12.md`.

- Laravel 11.57.2 → 12.74.0 (tinker 2.10; dev: collision 8.6, sail 1.41, pail 1.2, phpunit 11.5). `composer audit` reports no advisories.
- Every item in the upgrade guide checked against the code. Only two tests needed a change (MySQL table listing).
- Tests can no longer delete the real `storage/` folder when setup fails (`Tests\Support\UsesTemporaryStorage`).
- Checked with a real update from the v3.5.1 release zip to the v3.6.0 zip through the Update Manager, and a rollback.
- Claude reading lab reports moves to v3.7.0.

## v3.5.1

Dependency security updates. See `README_V3_5_1_SECURITY_UPDATES.md`.

- Updated every library within the existing version rules (Laravel 11.54.0 → 11.57.2, Guzzle 7.17, league/commonmark 2.10, Symfony 7.4.25 and others).
- `composer audit`: 46 advisories → 5. The 5 left are in Laravel 11 and need the Laravel 12 upgrade, which is next on the roadmap.
- Oil settings no longer shows a broken image when the letterhead file is missing.

## v3.5.0

Oil analysis, part 1: the core (Phase 4). See `README_V3_5_0_OIL_ANALYSIS.md`.

- Sample points (oil compartments) on assets, with application, oil, ISO VG grade, new-oil viscosity and capacity.
- "Add oil analysis" on plant and asset pages: readings typed in, where an empty value means not tested, never 0.
- Values rated in code against limits per application (the oil platform's rules and 60 starting limits). Viscosity is judged against the new-oil value. Severity comes with a reason, limitations and possible wear sources.
- Draft → review → approve, with interpretation and recommendations, a numbered report (`OIL-YYYY-NNNN`) and a letterheaded PDF (mPDF). Reports can be reopened and keep their number.
- Trends per sample point: every reading, charts with limit lines, and the change since the previous reading.
- Oil analysis menu (review queue, drafts, problems) and Admin → Oil settings (limits with per-client overrides, applications, letterhead and footer).
- New permissions `oil.view/create/review/delete/settings`. Management gets all of them; Salesperson gets view and add, on their own clients only.
- Release builds keep only the DejaVu fonts of mPDF (the zip is 42 MB instead of 82 MB).

## v3.4.0

Assets and installed equipment (Phase 3). See `README_V3_4_0_ASSETS_EQUIPMENT.md`.

- New plant page: the plant's assets grouped by area, with due and overdue service counts, and the plant's contacts.
- Assets (the client's machines, such as Mill A): type, optional area, make, model, serial, criticality, status, notes and photos.
- Installed equipment on assets: the type is picked first, then core fields plus extra fields per type (e.g. a filter's micron rating). Includes service interval, last service and next due, with overdue and due-soon flags.
- Service history with photos; the newest service sets last service. Replace keeps the old item and its history, linked to the new one.
- Photos are shrunk on the phone before upload, resized with a thumbnail on the server, kept privately and served only after a permission check.
- Admin → Asset settings: management adds and removes asset types, equipment types and their extra fields. Entries in use are hidden rather than deleted.
- New "Assets & Equipment" permissions: `assets.view/create/edit/delete/service` and `asset_settings.manage`. Management gets all of them; Salesperson gets view, add and record service, on their own clients only.
- Changes are logged in the client history, and deletes can be restored.

## v3.3.0

Client hierarchy (Phase 2). See `README_V3_3_0_CLIENT_HIERARCHY.md`.

- "Customers" becomes Clients (`/clients`; old `/customers` links redirect), structured as Client > Site > Plant.
- Clients hold only the name, where they are and what they do. Existing customers are kept, with their earlier details shown read-only.
- Sites need a town and province, with an optional address and GPS pin and a map link. A site can have any number of plants.
- Contacts are site-wide or on one plant. The role is picked first and decides which details are required. There are 12 default roles, editable under Admin → Contact roles.
- Client summary page: one card per site, site-wide contacts first, then each plant with its contacts and roles.
- New add-only Salesperson role. Salespeople add clients, sites, plants and contacts, can't edit, delete or restore, and only see their own clients.
- New permissions `clients.create`, `clients.edit`, `clients.delete`, `clients.restore`, `clients.view_all` and `contact_roles.manage`. Roles that held `clients.manage` get create, edit, delete and view-all.
- Every add, edit, delete and restore is recorded with who did it and the old and new values. Deleting hides a record and can be undone.
- Similar existing clients are shown while a new one is typed, to prevent duplicates.
- Removed the unused v2.2 CRM client controller and views.

## v3.2.0

Security and install fixes from the Phase 1 audit. See `README_V3_2_0_SECURITY_INSTALL_FIXES.md`.

- Fixed a critical permission hole: anyone allowed to edit employees could give themselves or others the System Administrator role or any permission. Role levels now limit who may give which roles. People may only give permissions they hold, may only change people ranked below them, and never a System Administrator.
- The System Administrator can't remove their own role or deactivate themselves.
- Role editing is limited to roles ranked below your own, without raising them or adding permissions you lack.
- Employee and role forms show out-of-reach roles and permissions as locked. Edit and Deactivate buttons are hidden for people you can't change.
- Deactivated accounts get no access, even with the System Administrator role.
- Login locks for a minute after five wrong passwords for the same email and IP.
- A fresh install now creates every table, column, permission, setting and holiday that the old `/updates/vX-Y-Z` pages add (new migration, and `App\Support\LegacyUpdateSchema`). Existing sites are left unchanged.

## v3.1.0

New look, part 1: the whole site switches to the new light design. See `README_V3_1_0_NEW_LOOK.md`.

- New design system in `public/css/iso.css`, with light colours, cards, buttons, status pills, tables and forms. Every page uses it.
- New layout: a dark sidebar grouped into Workspace, Operations and Admin, with line icons (`<x-icon>`), a clean top bar, and a slide-in menu on tablets and phones.
- Rebuilt dashboard. "Import attendance" is the main button, "Needs attention" gathers what's waiting, and the personal widgets look new. Medium and large attendance widgets show today's clock-ins.
- The dashboard and shortcut editors can now be reordered with Move up / Move down buttons, which work on touch screens.
- Restyled login, change password, access denied, installer and "Finishing the update" pages.
- Pages with their own dark colours (calendar, vehicles, customers, settings and others) now read correctly in the light theme.
- Fixed System settings ordering using MySQL-only SQL, which also failed in tests.
- Added a test that opens every page as an administrator, on both SQLite and MySQL.

## v3.0.1

- Fixed the update failing with a bare "503 Service Unavailable" on sites with large tables. The database backup taken before an update loaded each table into memory at once, which shared hosting kills. It now streams rows: a 200,000-row table peaked at 109 MB before and 18 MB now.

## v3.0.0

Update Manager, ported from Jarvis. See `README_V3_0_0_UPDATE_MANAGER.md` and `docs/updates.md`.

- Added System Settings → Updates (`/settings/updates`), with the new `platform_updates.manage` permission. It installs GitHub releases with a database backup first, runs database migrations and a health check, and switches back by itself on failure.
- Added rollback to any of the last 3 installed versions, code only or with the database as that version left it, and an update history kept outside the database.
- Added safety nets outside Laravel: the front door switches back if a new version can't start, `cron.php` undoes an update that was never finished, and `recovery.php` works with a recovery key.
- New server layout: releases, shared settings and storage live in a private folder outside `public_html`, and the site is served without `/public` (old links redirect). `iso-setup.php` moves a v2.8.x site across once.
- Database changes are now Laravel migrations. The stock migrations only create missing tables, and the old `/updates/vX-Y-Z` pages remain.
- Added the release workflow and `scripts/build-release.sh`. Release zips include `vendor/`.
- Fixed `/install` failing on MySQL with "There is no active transaction".
- Fixed `composer.json` scripts and removed the machine-specific `cache-dir`.

## v2.8.0 Foreign Key Hotfix

- Fixed MySQL error `1059 Identifier name is too long` during the v2.8.0 update.
- Replaced long auto-generated Laravel foreign-key names with short explicit constraint names in the v2.8.0 compliance update tables.
- No functional modules were changed; this only repairs the database update step.

## v2.8.0

Employee Compliance Management Phase 1, Phase 2 and Phase 3.

- Added database-driven employee document types.
- Added required document rules/matrix by all employees, departments, roles and basic job-title matching.
- Extended employee documents with document type linkage, issue date, approval status, approval/rejection audit fields, sensitivity, medical flags and replaced-document link.
- Added document approval workflow with pending, approve and reject states.
- Added employee compliance overview with missing, expired, expiring soon, awaiting approval and compliance percentage.
- Added company policy module with versions, assignments and acknowledgement tracking.
- Added policy acknowledgement reporting for acknowledged and missing employees.
- Added medical compliance records with fit/restricted/unfit/pending status and sensitive access rules.
- Added licence compliance records for Driver’s Licence, PDP, Forklift Licence, Equipment Operator Certificate, Site Access Certificate and other permits.
- Added dashboard compliance widget and employee profile compliance sections.
- Added sensitive document download permission checks.
- Added permissions for document types, employee compliance, document approval, policies, medical compliance and licence compliance.

## v2.7.1

Customer site contact people and delete-control update.

- Added contact people under Customer Site / Location.
- Added contact types: Accounts, Stores, Foreman, Engineer and Other.
- Contact details include name, position/title, phone, mobile/WhatsApp, email, status and notes.
- Added ability to delete contact people under a site/location.
- Added visible delete controls for client sites/locations.
- Added visible delete controls for customers.
- Added permissions `site_contacts.view` and `site_contacts.manage`.
- System Administrator permissions are re-synced.

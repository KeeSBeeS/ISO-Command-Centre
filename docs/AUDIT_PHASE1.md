# Phase 1 audit: ISO Command Centre

Audit date: 28 November 2026. Code audited: `main` at v3.1.0 (`68c004f`).
Also inventoried: the oil platform on `KeeSBeeS/Oil-Report`, branch `claude/oil-analysis-platform-44inch`.

This is a report only. The fixes are tracked in `ROADMAP.md` (Phase 1B). B1, B2, B3, B4 and B7 are fixed in v3.2.0.

Status labels used below:

- **Broken:** fails or is unsafe as it stands.
- **Missing:** documented as shipped, but the code is not in the repository.
- **Orphaned:** the code is in the repository but cannot be reached (no route, no table).
- **Incomplete:** partly built.

---

## 1. Summary

1. **About 9 releases' worth of code was never committed to Git.** The repository starts with a snapshot of v2.6.11. After that, v2.6.12, v2.6.13, v2.6.14, v2.7.0, v2.7.1 and v2.8.0 were only "version marker" and release-note commits. Their code never reached Git. Features from the earlier v1.8–v2.4 updates were already missing in the v2.6.11 snapshot.
2. **v3.x releases are built from Git, so they don't contain those features.** If the live site has been updated to v3.0.x or v3.1.0, those features have disappeared from the live site. The database tables are still there: no migration drops anything.
3. **The best recovery source is probably on the server.** The v3.0.0 move kept the old site in `ISO_HOME/releases/v2.8.5/`. That folder should contain the code that Git lacks.
4. **There is a critical permission hole.** Anyone with `employees.edit` (Managers have it by default) can give any user, including themselves, the System Administrator role or any direct permission. They can also edit or deactivate your own account.
5. **A fresh install can't set itself up fully.** `/install` creates only part of the schema. The rest comes from the old `/updates/vX-Y-Z` pages, several of which no longer exist.
6. **The Update Manager, release workflow and v3.1 design system are sound.** They are the newest, tested part of the code. Nothing in this audit needs them changed, apart from the gaps above.

### Test run (28 Nov 2026, SQLite)

`php artisan test`: **43 passed, 2 skipped** (the MySQL backup tests need a MySQL server, which the release workflow provides). `EveryPageTest` opens every routed page as System Administrator without a 500 error. The problems below are in code no route reaches, or in permission logic that the tests don't cover.

---

## 2. Features removed or never committed (Git history)

### 2.1 The v2.6.12 to v2.8.0 gap

Commits `dfdc65a` to `a108551` (7–9 July 2026) change only `VERSION`, `CHANGELOG.md` and `README_V*.md`. A file-by-file comparison of the v2.6.11 release zip with the first commit (`375f043`) shows they are identical, so the repository's code baseline is v2.6.11.

| Version | Documented feature | In the repo? |
|---|---|---|
| v2.6.12 | Attendance reporting period from the 20th to the 20th | **Missing** |
| v2.6.12 | Late and early-leave exception dashboard, per-employee period summaries | Partly present: early-leave logic arrived later with v2.8.1 |
| v2.6.12 | Emailing the attendance exception report; early-leave columns in the CSV export | **Missing** (there is no export or email route) |
| v2.6.12 | Core attendance settings for cut-off times and report recipient | Partly present (v2.8.1/v2.8.2 work) |
| v2.6.13 | Check-in and checkout windows, recalculating existing records | Partly present (v2.8.1/v2.8.2) |
| v2.6.13 | Employee profile document list "restored" | Present |
| v2.6.14 | Sortable `/employees` headings (name, department, role) | **Missing** |
| v2.7.0 | Customer > Site > Equipment (permanent or rented) | **Missing** |
| v2.7.0 | Site medical requirements, assigning employees to sites, site compliance check | **Missing** |
| v2.7.0 | Old ZIP-based update manager | Replaced by the v3.0.0 Update Manager (intended) |
| v2.7.1 | Site contact people (Accounts, Stores, Foreman, Engineer, Other), delete controls, `site_contacts.*` permissions | **Missing** |
| v2.8.0 | Employee compliance: document types, required-document matrix, approvals, sensitive and medical flags | **Missing** |
| v2.8.0 | Company policy module: versions, assignment, acknowledgements, report | **Missing** |
| v2.8.0 | Medical (fit-for-duty) and licence compliance records | **Missing** |
| v2.8.0 | Dashboard compliance widget, permissions for all of the above | **Missing** |
| v2.8.1–v2.8.5 | Attendance timing, drill-down, CSV detail, history | Present (committed) |

Two one-off scripts from 17 July 2026 (`public/iso-employee-policy-*hotfix.php`) patched the live employee page for the v2.8.0 vehicle-policy status. This suggests the live site was running the v2.8.0 compliance code at that point.

### 2.2 Features lost before the v2.6.11 snapshot (v1.8–v2.4)

The views for the `/updates/v1-8`, `v1-8-1`, `v1-8-2`, `v2-0`, `v2-1`, `v2-2`, `v2-2-1`, `v2-3` and `v2-4` pages still exist in `resources/views/updates/`. Their controller methods and routes are gone, and so is the code that created their tables. The old release zips (v2.6.8–v2.6.11) contained only changed files and don't include them either.

| Version | Feature | State in the repo |
|---|---|---|
| v1.8–v1.8.2 | Vehicle analytics graphs and **vehicle PDF report export** | `VehicleReportBuilder` exists but nothing calls it, and there is no export route. **Orphaned** |
| v2.0 | Calendar events table, sick-status workflow, encrypted attachments | `CalendarEvent` and `EmployeeSickRecord` models exist, but no code creates their tables. `calendar/create.blade.php` posts to a route that doesn't exist (`calendar.store`). **Orphaned** |
| v2.1 | Director "sick to unpaid" override, sick-note clearing routes | **Missing** |
| v2.2–v2.3 | CRM clients with sites, contacts, contact roles and distance from the office | `ClientController`, `CrmClient*` models and `clients/*` views all exist, but there are no routes and no code creates the `crm_*` tables. **Orphaned** |
| v2.2 | Director-only removal of leave entries | **Missing** |
| v2.4 | Annual leave allocation and balance tracking | `LeaveBalanceService` and `EmployeeLeaveAllocation` exist. No code creates the table. **Orphaned** |
| v2.4 | Overtime register linked to client sites | `OvertimeController`, model and views exist, with no routes or table. **Orphaned** |
| v2.5 | Settings page with public-holiday sync | `SettingsController` and `settings/index` exist with no routes. Holiday sync is unreachable. **Orphaned** |

### 2.3 What this means for the live site

- **If the live site is still on v2.8.5,** all of these features are probably working there. Updating it to any v3.x release would remove them.
- **If it is already on v3.0.x or v3.1.0,** they have already disappeared. The data is still in the database, because v3 migrations only add.

**Action needed from you:** see the questions in section 7.

---

## 3. Broken

| # | Area | Problem | Evidence |
|---|---|---|---|
| B1 | **Permissions (critical)** | A user with `employees.edit` can assign any role, including `system-administrator`, and any direct permission, to anyone including themselves. They can also edit or deactivate the top-level user. A user with `roles.edit` can edit the System Administrator role. There is no level or "can't grant more than you have" check. | `EmployeeController.php:90-92, 206-208`; `RoleController.php:55-66` |
| B2 | Permissions | A deactivated user who holds the System Administrator role still passes `CheckPermission`, because the middleware checks the role before the user's status. (`hasPermission()` checks status correctly, and login blocks inactive users, so the risk is low.) | `CheckPermission.php:19` |
| B3 | Fresh install | `/install` creates 21 tables. Leave requests, public holidays, system settings, customers, vehicle tracking, quick actions and others are created only by the old `/updates/vX-Y-Z` pages. A brand-new site has to run those pages by hand, and the tables for the missing steps (v2.0–v2.4) can't be created at all. | `InstallController::createTables()`; `UpdateController` |
| B4 | Fresh install | 14 permissions used by routes are not in `InstallController::defaultPermissions()`, including `leave.*`, `calendar.view`, `core_settings.*`, `google_api_settings.*` and `vehicle_tracking.*`. Only the old update pages create them. | Cross-check of `routes/web.php` against the installer |
| B5 | Views | Views check permissions that are never created: `clients.create`, `clients.edit`, `clients.delete`, `clients.sites.manage`, `clients.contacts.manage`, `overtime.manage`, `settings.core` and `settings.permissions`. Only the System Administrator can ever see those buttons. All of them are in orphaned views. | `clients/*.blade.php`, `overtime/*`, `settings/index` |
| B6 | Views | Route names used but never defined: `calendar.store`, `clients.*` (11 names), `overtime.*` (5 names), `settings.index`, `settings.update`, `settings.sync_holidays` and `register`. Opening any of these views would cause a 500 error. None can be reached today. | `route()` cross-check |
| B7 | Login | There is no throttling on login attempts, so passwords can be guessed without limit. | `AuthController::login` |

Things that work correctly and need no change: the cron URL keys use `hash_equals` and refuse an empty key; uploads are encrypted at rest; the Update Manager, backups and rollback are covered by tests.

---

## 4. Incomplete or untidy (lower priority)

- `app/Support/PlatformVersion.php` says 2.4.0. It is stale and nothing reads it.
- Defined permissions that nothing uses: `attendance.manage`, `calendar.reminders.view`, `public_holidays.view`, and `equipment.view` and `equipment.manage` (described as "Future module").
- `env()` is called directly in 5 classes (attendance mailbox, document reminders, cron). This works because the site never caches its config, but it would break if config caching were turned on.
- `.env.example` ships with `APP_DEBUG=true`. Live `shared/.env` should be checked to make sure it has `APP_DEBUG=false`.
- There are two parallel customer models: the routed `customers` table (flat: name, code, one contact, address) and the orphaned `crm_clients`, `crm_client_sites` and `crm_client_contacts`. Phase 2 must merge these into one hierarchy.
- `README.md` is the stock Laravel README, and `SOURCE_MANIFEST.md` and `FILES_INCLUDED.txt` are out of date.
- Leftover frontend build files (`package.json`, `vite.config.js`, `tailwind.config.js`) and `index.html_` are unused.

---

## 5. Permission matrix as it stands

### 5.1 How it works

- Permissions are rows in `permissions`. They are given to roles (`permission_role`) and directly to users (`permission_user`).
- `User::hasPermission()` returns true if the user is active and holds the System Administrator role, has the permission directly, or has a role that holds it.
- Routes use `CheckPermission:<slug>`, and views and the sidebar use `hasPermission()`.
- Role `level` (Employee 10, Manager 70, Director 100, System Administrator 110) is **only used for sorting**. It plays no part in authorisation.

### 5.2 Default roles

| Role | Level | What it gets |
|---|---|---|
| System Administrator (you) | 110 | Everything (bypasses every check) |
| Director | 100 | Every permission that existed when it was last synced |
| Manager | 70 | Employees (view, create, edit), departments view, customers view and manage, documents, attendance view and import, cron, leave types, vehicles (most) |
| Employee | 10 | Dashboard, customise own dashboard, own profile |

There is no Salesperson role yet.

### 5.3 Permissions by module (route-enforced)

| Module | Permissions |
|---|---|
| Dashboard | `dashboard.view`, `dashboard.customize`, `dashboard.quick_actions.manage` |
| Employees | `employees.view/create/edit/delete` |
| Departments | `departments.view/create/edit/delete` |
| Permissions | `roles.view/create/edit/delete`, `permissions.manage` (unused) |
| Customers | `clients.view`, `clients.manage` (a single permission for create, edit **and delete**) |
| Employee documents | `employee_documents.view/upload/manage` |
| Attendance | `attendance.view/import/manual_upload` |
| Leave | `leave.view/create/manage`, `leave_types.view/manage` |
| Calendar | `calendar.view` |
| Vehicles | `vehicle.view/create/edit/assign`, `vehicle.fuel.*`, `vehicle.documents.*`, `vehicle.service.*`, `vehicle.reminders.view` |
| Vehicle tracking | `vehicle_tracking.view/sync/link/settings.view/settings.manage` |
| Settings | `core_settings.view/manage`, `google_api_settings.view/manage`, `cron_jobs.view/run`, `platform_updates.manage`, `settings.manage` (44 old update routes) |

### 5.4 Gaps relevant to the coming phases

- `clients.manage` lumps add, edit and delete together. The add-only Salesperson rule in Phase 2 needs separate `create`, `edit` and `delete` permissions per level (client, site, plant, contact).
- Without a fix to B1, any Manager could turn themselves into a System Administrator, which would defeat the add-only Salesperson rule.

---

## 6. Update and deployment path: checks for the new work

- New tables must go into **migrations** that are idempotent (`Schema::hasTable` guards, short foreign-key names). Fresh installs should rely on migrations rather than adding more to `createTables()`.
- New permissions go into a migration **and** `InstallController::defaultPermissions()`.
- Any new runtime folder must be added to `scripts/build-release.sh`.
- The oil module's queue worker (`cron/worker.php`) must become a Laravel scheduled command run by the existing `cron.php` → `schedule:run`. Shared hosting can't run a separate daemon.
- The oil platform uses `mpdf/mpdf` and `smalot/pdfparser`. Both are pure PHP and can go into `composer.json`, and release zips already ship `vendor/`.

---

## 7. Oil platform inventory (for Phase 4)

Source: `Oil-Report` branch `claude/oil-analysis-platform-44inch` (20 commits, about 15,600 lines). It is plain PHP 8.1 on MySQL, with its own router, auth and views. Oil-Analysis contains only a README.

| Part | What it does |
|---|---|
| Hierarchy | `clients > sites > plants > sections > assets`. The extra **Section** level between Plant and Asset is not in your Phase 2 structure. |
| Samples | One uploaded lab PDF per sample, plus sample date, lab, machine and oil hours, and oil-changed flag. |
| AI extraction | Sends the **PDF itself** to OpenAI (`gpt-4o`) **or Anthropic (Claude)**, selectable in Settings. The model only transcribes values into JSON. PDFs only: photos are not supported yet. |
| Evaluation | Values are checked against the `limits` table **in PHP** (caution and critical thresholds per application, optionally per client). Severity is calculated in code, not by the AI. |
| Narration | The AI writes the interpretation text from the flags already calculated. |
| Reports | Draft → pending review → approved → released, then a PDF on the client's letterhead (mPDF). The model, prompt version, raw response and tokens are stored for audit. |
| Trends | `TrendService` and a trend view per asset. |
| Jobs | `jobs` table plus a cron worker, so AI calls don't block web requests. |
| Access | Staff roles (`admin`, `analyst`) and **client users** with scoped `access_grants` per client, site, plant, section or unit. |
| Tables to bring in | `samples`, `reports`, `limits`, `applications`, `jobs` and settings. `clients`, `sites`, `plants` and `assets` map onto the Phase 2 and 3 tables. `users` and `access_grants` map onto ISO users and permissions. |

---

## 8. Questions for you

1. **Live version:** is the live site on v2.8.5, v3.0.x or v3.1.0? Open System Settings → Updates, or the footer, to see.
2. **Recovering lost code:** can you download `releases/v2.8.5/` from the server through DirectAdmin's File Manager (zip it there, then download) and upload it here? With that I can restore the missing modules exactly as they were, instead of rebuilding them from release notes.
3. **Which lost features do you still want?** Employee compliance and policies (v2.8.0), overtime, leave allocation, vehicle PDF reports, sortable employees, the 20th-to-20th attendance period. The v2.7.x customer sites, equipment and site contacts will be replaced by Phases 2 and 3, so I suggest not restoring those separately.
4. **Existing customer data (your earlier question 3):** the code shows two possible stores: `customers` (in use) and `crm_clients`, `crm_client_sites` and `crm_client_contacts` (v2.2/v2.3), plus whatever tables v2.7.x added. In phpMyAdmin, can you tell me which of these tables exist on the live database and roughly how many rows each has? I'll move that data into the new Client > Site > Plant structure in Phase 2.
5. **The Section level:** the oil platform has Plant > **Section** > Asset. Should ISO keep a Section level (optional), or should Section become a field on the asset?

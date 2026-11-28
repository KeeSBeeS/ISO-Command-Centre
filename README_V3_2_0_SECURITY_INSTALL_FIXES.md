# ISO Admin Command Framework v3.2.0

## Security and install fixes

Fixes from the Phase 1 audit (`docs/AUDIT_PHASE1.md`, items B1, B2, B3, B4 and B7). Everyday use doesn't change. The changes are who may hand out access, and a fresh install that is complete from the start.

## Who may give access (B1, critical)

Before this release, anyone allowed to edit employees (Managers, by default) could give any user, including themselves, the System Administrator role or any permission. They could also edit or deactivate the System Administrator.

Role levels now decide who may do what:

- **The System Administrator** may change anyone and anything. They can't remove their own System Administrator role or deactivate themselves, so the site can't be left without one.
- **Everyone else:**
  - may only give or take roles **ranked below their own highest role**. A Manager (70) can give Employee (10), but not Manager, Director or System Administrator;
  - may only give direct permissions **they hold themselves**;
  - may only edit, reset the password of or deactivate people ranked **below** them, and never a System Administrator;
  - may edit their own details, but not their own roles or permissions;
  - with role-editing permission, may only edit roles ranked below their own. They can't raise a role to their own level or above, or add a permission they don't hold.
- **Locked options:** on the employee and role forms, roles and permissions outside your reach are greyed out and marked "locked". Saving keeps them exactly as they were. The server checks every rule, so they can't be bypassed.
- **Edit and Deactivate buttons** are hidden for people you can't change.

## Inactive accounts (B2)

A deactivated account gets no access at all, even if it still holds the System Administrator role.

## Login attempts (B7)

After five wrong passwords for the same email address from the same IP address, login is locked for one minute.

## Complete fresh installs (B3, B4)

A new install used to get only part of its tables and permissions from `/install`. The rest came from the old `/updates/vX-Y-Z` pages.

The new migration `2026_11_28_000000_add_tables_from_legacy_update_pages` adds everything those pages add, but only if it's missing:
- tables: system settings, public holidays, leave requests, quick actions, vehicle tracking and customers;
- the attendance and vehicle-tracking columns;
- 17 permissions and their default role grants;
- the default settings and public holidays.

`/install` runs the same code (`App\Support\LegacyUpdateSchema`). The installer's own permission list and default role grants now match a site that ran the update pages.

**On the live site this migration changes nothing,** because everything already exists. A test builds a database the way the live site was built and checks that it is identical before and after.

The old update pages stay for older sites.

## Update

Install v3.2.0 from System Settings → Updates. No manual steps.

## Database, permission and settings changes

- One migration that only adds missing tables, columns, permissions and rows. It changes no existing rows and no existing role assignments.
- No new permissions on the live site.

## Checked

- New tests:
  - `AccessControlTest` (14 tests, including a Manager trying to make themselves System Administrator);
  - `LegacyTablesMigrationTest`: the live site is unchanged, a fresh install is complete, and `/install` works even if `migrate` ran first;
  - `FreshInstallPagesTest`: every page on a fresh install without the old update pages.
- Full test suite on SQLite and MariaDB, including `EveryPageTest` and the database backup tests.
- The employee and role pages checked at phone (390px), tablet (820px) and PC (1280px) width, with no sideways scrolling.

## Changed files

- `app/Models/User.php` (`isSystemAdministrator`, `highestRoleLevel`, `canManageUser`, `canManageRole`, `assignableRoleIds`, `grantablePermissionIds`)
- `app/Http/Controllers/EmployeeController.php`, `RoleController.php`, `AuthController.php`, `InstallController.php`
- `app/Http/Middleware/CheckPermission.php`
- `app/Support/LegacyUpdateSchema.php` (new), `database/migrations/2026_11_28_000000_add_tables_from_legacy_update_pages.php` (new)
- `resources/views/employees/_form.blade.php`, `employees/index.blade.php`, `employees/show.blade.php`, `roles/_form.blade.php`, `roles/index.blade.php`
- Tests: `tests/Feature/AccessControlTest.php`, `LegacyTablesMigrationTest.php`, `FreshInstallPagesTest.php` (new); `EveryPageTest.php`, `tests/Support/InstallsIsoSchema.php`

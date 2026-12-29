# ISO Admin Command Framework v3.6.1

## Privacy and security

People see only what they should, attendance emails can't be lost, and the libraries are up to date.

## What changed

**Attendance**
- Employees only see their own attendance on the attendance pages, the dashboard and the calendar.
- System Administrators, Directors and Managers still see everyone, through the new permission **View All Attendance** (`attendance.view_all`). Import History needs it too.
- A custom role that should see everyone's attendance needs this permission added under Permissions.
- Fixed: attendance links from the calendar and the employee page could open another person's records.

**Documents**
- Only the System Administrator can open medical documents, sick notes and warnings (new permission **Open Sensitive Documents**, `employee_documents.view_sensitive`). Others see that the document exists, its title and expiry date, but not the file, file name or notes. Managers can still upload them.
- New employee and vehicle documents are encrypted on the server. Files uploaded earlier still open and are encrypted in a later release.

**Attendance emails**
- An email is only deleted when every row in its CSV files was imported. If a file fails, or a row has no matching employee, the email stays in the mailbox.
- Import History lists those files under **Needs attention**. Correct the employee, mark the email as unread and use Fetch Email again, or upload the CSV file.

**Dashboard**
- Widgets only show an Open link when the person may open that page.

**Libraries**
- 36 library updates, including Laravel 12.74.0 → 12.78.0, Guzzle 7.19.2 and Symfony 7.4.27. `composer audit` reports no advisories.

## Update

Install v3.6.1 from System Settings → Updates. There are no manual steps.

**Keep the `APP_KEY` in `shared/.env` safe.** Encrypted documents can't be opened without it. Keep a copy of `shared/.env` somewhere safe outside the server.

**Switching back to v3.6.0:** documents uploaded with v3.6.1 can't be opened there. They open again once v3.6.1 or newer is installed.

## Database, permission and settings changes

Migration `2026_12_29_000000_add_privacy_permissions` adds the two permissions and gives them to the roles above. It is safe to run again, and keeps later changes made in the role editor. No existing data is changed.

## Checked

- Full test suite on SQLite (116 passed; the 2 MySQL-only backup tests ran separately on MariaDB and passed). The page, install, access, client, asset, oil and new privacy tests also passed on MariaDB 10.11.
- A real update: v3.6.0 was installed from its release zip, documents and attendance were added, and it was updated to the v3.6.1 zip with the setup file. The migration, permissions, old files and new encrypted files were then checked as administrator, manager and employee.
- The changed pages at phone (390px), tablet (820px) and PC (1280px) width: no errors and no sideways scrolling of the page.
- Not tested: a real mailbox. The rule that decides whether an email may be deleted is covered by tests.

## Changed files

- `app/Http/Controllers/`: Attendance, Calendar, CronJob, Dashboard, EmployeeDocument, Install, Vehicle
- `app/Models/`: AttendanceImport, EmployeeDocument, User
- `app/Services/`: AttendanceMailboxImporter, EncryptedAttachmentStorage
- `resources/views/`: attendance, cron_jobs, dashboard, employee_documents, employees, profile
- `routes/web.php`, `composer.lock`
- `database/migrations/2026_12_29_000000_add_privacy_permissions.php` (new)
- `tests/Feature/PrivacyTest.php` (new)
- `VERSION`, `CHANGELOG.md`, `ROADMAP.md`, `CLAUDE.md`

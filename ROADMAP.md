# ISO Command Centre roadmap

This roadmap covers making ISO Command Centre the central platform for the company. It brings in the client hierarchy, client assets and installed equipment, and the oil analysis module.

Rules for every phase:

- I propose the plan for each phase and wait for your approval before writing code.
- Every update bumps `VERSION` and adds a `CHANGELOG.md` entry and a `README_V<version>_<TOPIC>.md` note.
- Database changes are idempotent migrations. New permissions go in a migration and in the installer.
- Every update ships as a GitHub release through the Update Manager.
- Every change is tested, including `EveryPageTest` on SQLite and MySQL. Every changed page is checked at phone, tablet and PC widths.
- No existing feature is removed.

Version numbers below are planned and may shift if a phase splits.

Status key: ✅ done · 🔄 in progress · ⏳ waiting for approval or answers · ⬜ not started

---

## Phase 1: Audit ✅

- ✅ Full codebase audit, git history review and permission matrix: `docs/AUDIT_PHASE1.md`
- ✅ Oil platform inventory (same document, section 7)
- ✅ Your answers (28 Nov 2026):
  - The live site is on v3.1.0, so the lost features are already gone there.
  - The v2.8.5 release folder will not be supplied.
  - The lost features are **not** to be restored.
  - Only the data in the `customers` table is carried into the new client hierarchy. The `crm_*` tables are ignored.
  - Section level: decided in Phase 2 (recommendation: an optional "Area / section" field on the asset rather than a separate level).

## Phase 1B: Fixes from the audit ✅

### v3.2.0: Security and install fixes ✅

- ✅ **B1 (critical):** stop privilege escalation. Only people at or above a role's level may grant it. Nobody can grant a permission they don't hold. Only the System Administrator can grant System Administrator, edit that role, or edit or deactivate System Administrator accounts.
- ✅ **B2:** `CheckPermission` checks that the user is active before the System Administrator bypass.
- ✅ **B7:** throttle login attempts.
- ✅ **B3/B4:** add a "baseline" migration that creates every table and permission the old `/updates/vX-Y-Z` pages created, guarded and idempotent. A fresh install then works without running those pages. The old pages stay for older sites.
- ✅ Tests for each fix.

### Lost features: not restored

You decided not to restore the features lost between v1.8 and v2.8.0. Their unreachable leftover code (B5, B6) stays as it is for now. Phase 2 proposes removing the old CRM client code, because the new client module replaces it.

## Phase 2: Client hierarchy ✅ (v3.3.0)

Client > Site > Plant (> Asset > Installed equipment in Phase 3)

Decisions (28 Nov 2026):
- salespeople see only their own clients;
- the menu is renamed to Clients;
- the contact role list will be refined later;
- one set of add, edit and delete permissions covers the whole hierarchy;
- Section becomes an optional field on assets;
- the old CRM code is removed.

- ✅ The `customers` table is the client table, with new `location` and `industry` columns. Existing customers are kept, and their earlier details are shown read-only.
- ✅ New tables `client_sites` (town and province required, with an optional address and GPS pin), `client_plants`, `client_contacts` (site-wide or per plant) and `contact_roles` (12 default roles, with the fields each one requires).
- ✅ Permissions `clients.create`, `clients.edit`, `clients.delete`, `clients.restore`, `clients.view_all` and `contact_roles.manage`. A Salesperson role that can only add and only sees its own clients.
- ✅ Client list and summary page: one card per site, site-wide contacts first, then each plant with its contacts.
- ✅ Change log `client_changes` and restorable deletes.
- ✅ A warning about similar clients while a new name is typed.
- ✅ Removed the unused v2.2 CRM client controller and views.
- ⬜ Refine the contact role list with you.

## Phase 3: Assets and installed equipment ✅ (v3.4.0)

Decisions (28 Nov 2026):
- assets and equipment get their own permissions in the matrix, for management and for the salesperson whose client it is;
- salespeople view and add;
- oil sample points come in Phase 4;
- service intervals with overdue flags are included;
- management can add and remove the lists and fields.

- ✅ A plant page, with assets grouped by area and due and overdue counts.
- ✅ `client_assets`: name or tag, type, area, make, model, serial, criticality, status, notes and photos.
- ✅ `installed_equipment`: type first, core fields, extra fields per type (`equipment_fields`, values in a JSON `details` column), service interval and next due.
- ✅ `equipment_services` history with photos. Replace keeps the old item linked.
- ✅ `client_photos`: shrunk on the phone, resized with a thumbnail on the server, private and permission-checked.
- ✅ Admin → Asset settings: asset types, equipment types and their fields.
- ✅ Permissions `assets.view/create/edit/delete/service` and `asset_settings.manage`.
- ⬜ Refine the field lists with you.

## Phase 4: Oil analysis module 🔄

Source: `Oil-Report` branch `claude/oil-analysis-platform-44inch`. This is a clean import of the module only, with no data migration.

Decisions (28 Nov 2026):
- two releases;
- management and salespeople add readings, and only management approves;
- the report uses your letterhead;
- client logins come later;
- Claude Opus 5.5 reads lab reports, through the official PHP SDK.

### v3.5.0: oil core ✅

- ✅ Sample points (`oil_sample_points`) on assets: application, oil, ISO VG grade, new-oil viscosity, capacity.
- ✅ Readings (`oil_samples`) with one row per value (`oil_sample_values`). Empty means not tested, never 0.
- ✅ Rating in code (`App\Oil\OilEvaluator`, the oil platform's rules), with band limits judged against the new-oil value.
- ✅ Limits (`oil_limits`, 60 from the oil platform) per application, with per-client overrides, and applications (`oil_applications`).
- ✅ Draft → review → approve, a numbered report and a letterheaded PDF (mPDF). Reopen keeps the number.
- ✅ Trends per sample point, the change since the previous reading, and the Oil analysis overview.
- ✅ Permissions `oil.view/create/review/delete/settings`.

### v3.8.0: Claude reading ⬜ (moved for the Laravel 12 upgrade, then for the December 2026 audit fixes)

- ⬜ Upload a lab report PDF or photo; Claude Opus 5.5 extracts the values with structured outputs, using the oil platform's extraction rules, including older columns on the same report.
- ⬜ Side-by-side check of the extracted values against the original before rating.
- ⬜ Claude drafts the interpretation from the code-calculated flags; the reviewer edits it.
- ⬜ Background processing through `cron.php` → `schedule:run`, with a "Reading the report…" page.
- ⬜ API key under Oil settings, stored in `shared/.env`; refusal handling; recorded test replies, plus a live run on your sample reports with your approval.
- ⏳ From you: 2–3 real lab reports (and one phone photo) to test with, and an Anthropic API key.

## Maintenance ⬜

- ✅ **v3.5.1, dependency security updates.** All libraries updated within the existing version rules (Laravel 11.57.2). `composer audit` went from 46 advisories to 5.
- ✅ **v3.6.1, privacy and security** (from the December 2026 audit): own attendance only, sensitive documents for the System Administrator only, encrypted uploads, safe attendance emails, library updates.
- ⬜ **v3.6.2, attendance, leave and settings**: one late rule (a clock-in after 06:15 is late, from now on only), Directors approve managers' leave, only working days count, no overlapping requests, a public holidays page, South African time, System Settings that work, a connection check page, and encrypting the document files uploaded before v3.6.1.
- ⬜ **v3.7.0, overtime and leave balances**: rebuilt on the current clients, sites and leave requests. This replaces the November decision not to restore them.
- ✅ **v3.6.0, Laravel 12 upgrade** (Laravel 12.74.0). `composer audit` shows 0 advisories. The tests were made safe so they can never delete the real `storage/` folder. A real v3.5.1 → v3.6.0 update was run end to end through the Update Manager.

---

## Change log of this roadmap

- 2026-11-28: First version, written after the Phase 1 audit.
- 2026-12-29: v3.6.1 built and tested. Added v3.6.2 and v3.7.0; Claude reading moves to v3.8.0.
- 2026-11-30: v3.6.0 Laravel 12 upgrade built and tested; Claude reading moves to v3.7.0.
- 2026-11-29: v3.5.1 dependency security updates built and tested; Laravel 12 upgrade added.
- 2026-11-28: v3.5.0 (Phase 4 core) built and tested. Added the dependency security item.
- 2026-11-28: v3.4.0 (Phase 3) built and tested.
- 2026-11-28: v3.3.0 (Phase 2) built and tested.
- 2026-11-28: v3.2.0 built and tested.
- 2026-11-28: Recorded your answers. Dropped the restore release and renumbered the later phases.

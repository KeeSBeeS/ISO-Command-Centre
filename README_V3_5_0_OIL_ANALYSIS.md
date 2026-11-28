# ISO Admin Command Framework v3.5.0

## Oil analysis, part 1: the core (Phase 4)

Oil readings are now kept against a **sample point** (one oil compartment, such as Mill A's main gearbox). Each reading is rated against limits in code, reviewed, approved into a letterheaded PDF report, and kept for trends. This release is the oil platform's design rebuilt inside ISO, as a clean import with no old data.

Claude reading a lab report from a PDF or photo comes in v3.6.0. In this release, readings are typed in.

## What's new

**Sample points** (Oil analysis section on an asset page)
- Fields: name (e.g. "Main gearbox"), application (gearbox, hydraulic, diesel engine, …), oil brand and product, ISO VG grade, new-oil viscosity at 40 °C and 100 °C, capacity and notes.
- The application decides which limits apply.
- The ISO VG grade (or the new-oil viscosity) lets viscosity be judged: ±10% caution and ±20% critical for most applications. The oil platform listed these limits but could never apply them, because it didn't know the new oil's viscosity.

**Add oil analysis** (button on plant and asset pages)
- Pick the asset, then the sample point. A new sample point can be added on the spot.
- Enter the sample details: date, lab, lab number, machine and oil hours, ISO 4406 code, and whether the oil was changed.
- Enter the values: wear metals, contamination, additives and fluid condition, with the common ones first and the rest under "More". Each field shows the last reading's value.
- **An empty field is "not tested" and is never stored as 0.** A reading with nothing measured is rated "Monitor", never "Normal".

**Rating** (in code, never by AI)
- Every value is compared with the limits for that application, giving OK, Caution or Critical. The reading's severity is Normal, Monitor, Caution or Critical, with a sentence naming what's out of limits.
- The rules are the oil platform's: two identical readings always get the same rating, and every flag points at a limit.
- Each value keeps the limits it was judged with. Approved reports never change afterwards.
- A "Limitations" list says what couldn't be judged and why.
- Wear metals show a possible source for the application, e.g. "Gear teeth, shafts, bearing races". These are indications, not diagnoses.

**Review and approval**
- A reading is a draft, then waiting for review, then approved.
- Whoever entered a draft can fix it until they send it; after that, only reviewers can change it.
- The reviewer writes the interpretation and recommendations, then approves. That gives the report a number (`OIL-2026-0001`, …) and makes the PDF.
- Approved reports can be reopened for a correction. They keep their number, and approving again replaces the PDF.

**Report PDF**
- The report has your letterhead and footer, client, site, plant, asset and sample point details, the severity box, interpretation and recommendations.
- Each value appears with the previous reading, an arrow for the change, its limits and status, followed by the limitations.
- It can be viewed in the browser or downloaded. PDFs are kept privately and only served after the visibility check.

**Trends** (sample point page)
- Every reading is listed, newest first.
- Each parameter with two or more readings gets a chart with its caution and critical lines, or the viscosity bands around the new-oil value.
- The reading page shows the change since the previous reading: red when worse, green when better, grey when there's no limit to judge by. Changes under 5% are ignored as lab noise.

**Oil analysis menu** shows readings waiting for review, drafts, caution and critical results, and all readings, across the clients you may see.

**Oil settings** (Admin)
- **Limits:** per application, with "too high", "too low" and "band around new oil" rules and an optional source. A limit can also override the default for one client only. The oil platform's 60 starting limits are included.
- **Applications:** add your own, or hide ones you don't use.
- **Report:** the letterhead image and footer text.

## Permissions (new "Oil Analysis" group)

| Permission | Who has it after the update |
|---|---|
| View Oil Analysis (`oil.view`) | Management (every role that can edit clients), Salesperson |
| Add Oil Readings (`oil.create`) | Management, Salesperson |
| Review & Approve Oil Reports (`oil.review`) | Management |
| Delete Oil Readings (`oil.delete`) | Management |
| Manage Oil Settings (`oil.settings`) | Management |

What someone can see follows the client: a salesperson only sees readings on their own clients. Deleted sample points and readings can be restored from the client page, and every change is in the client history.

## Update

Install v3.5.0 from System Settings → Updates. Then, under Admin → Oil settings, upload your letterhead and check the limits for the applications you use.

## Database, permission and settings changes

Migration `2026_12_15_000000_add_oil_analysis`. Every step only adds what is missing:
- new tables `oil_applications` (10 seeded), `oil_limits` (60 seeded from the oil platform), `oil_sample_points`, `oil_samples` and `oil_sample_values` (one row per measured value);
- the 5 permissions above.

Lists and limits are only seeded when their table is created, so limits you edit are never overwritten.

**New Composer package:** `mpdf/mpdf` 8.3 (pure PHP) for the PDF reports.
- The release build keeps only the DejaVu fonts the report uses, so the zip grows from 26 MB to 42 MB rather than 82 MB.
- The 5 other packages it brings in are `mpdf/psr-http-message-shim`, `mpdf/psr-log-aware-trait`, `myclabs/deep-copy`, `paragonie/random_compat` and `setasign/fpdi`.

## Checked

- Tests:
  - `OilEvaluatorTest`, 7 tests: every rating rule (upper, lower and band limits, the band around new oil, "not tested" vs 0, escalation, values without limits).
  - `OilAnalysisTest`, 10 tests:
    - the whole flow, from entry through review and approval to a real PDF, with report numbering and reopening;
    - salespeople can add but not approve or change sent readings, and can't reach other clients;
    - trends and the change arrows;
    - per-client limit overrides;
    - changing a sample point re-rates only open readings;
    - delete, restore and the history log;
    - the overview.
  - `OilMigrationTest`, 2 tests: a v3.4.0 site gets the tables, limits and access, and running it again keeps edited limits.
- Full suite on SQLite (107 passed, 2 MySQL-only tests skipped) and MariaDB (109 passed).
- Every new page checked at phone (390px), tablet (820px) and PC (1280px) width, as a salesperson and as an administrator, with no sideways scrolling and no errors. A report was approved through the page and its PDF checked page by page.
- The release zip was built, and the report PDF also renders with only the DejaVu fonts present.

## Changed files

- **New:**
  - `app/Oil/` (`Parameters`, `LimitSet`, `Evaluation`, `OilEvaluator`, `TrendService`, `ReportRenderer`);
  - models `OilApplication`, `OilLimit`, `OilSamplePoint`, `OilSample`, `OilSampleValue`;
  - controllers `OilSamplePointController`, `OilSampleController`, `OilOverviewController`, `OilSettingsController`;
  - views `resources/views/oil/*`;
  - the migration and tests.
- **Changed:**
  - `routes/web.php`, `layouts/app.blade.php` (Oil analysis and Oil settings menu items);
  - the asset page (Oil analysis section) and plant page (Add oil analysis);
  - `ClientAssetController`, `CustomerController` (restore and the deleted list), `Concerns/ScopesClientAccess`, `ClientAsset`;
  - the client history page (shows list values);
  - icons, `InstallController`;
  - `scripts/build-release.sh` (mPDF fonts), `composer.json` and `composer.lock`;
  - `EveryPageTest` and the earlier migration tests.

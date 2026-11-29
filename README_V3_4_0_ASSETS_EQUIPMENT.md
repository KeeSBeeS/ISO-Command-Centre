# ISO Admin Command Framework v3.4.0

## Assets and installed equipment (Phase 3)

The hierarchy now goes all the way down: **Client > Site > Plant > Asset > Installed equipment**.

## What's new

**Plant page** (open a plant from the client page)
- The plant's assets, grouped by area (e.g. Milling, Conveying), with type, make and model, criticality, status and equipment count.
- Totals at the top: assets, installed equipment, service due soon and overdue.
- The plant's contacts.

**Assets** (the client's machines, such as Mill A)
- Fields: name or tag, type, optional area / section, manufacturer, model, serial number, criticality (A, B or C), status (In service, Standby, Out of service, Decommissioned) and notes.
- The area box suggests areas already used on the plant, so spellings stay the same.
- Photos, such as the nameplate and an overall view.

**Installed equipment** (what we fit or service on an asset)
- Pick the type first: Filter, Breather, Automatic lubricator, Oil conditioning unit, Level / sight glass, Sample port, Magnetic drain plug, Quick-connect or Other.
- Every type has the same core fields:
  - position on the asset, manufacturer, model or part number;
  - serial number(s), quantity;
  - installed date and by whom, and whether we supplied it;
  - service interval, last service and status;
  - notes and photos.
- Each type adds its own **extra fields**. For example, a filter has micron rating, beta ratio, element part number, media, flow rate and housing type.
- **Service history:** each service records the date, what was done, who did it, notes and photos. The newest one sets "last service".
- With a service interval, "next due" is worked out automatically. Overdue items show in red, and items due within 14 days in amber, on the asset and plant pages.
- **Replace:**
  - adds a new item with the same details;
  - marks the old one Replaced and keeps its history;
  - links the two.

  Recording a "Removed" service marks the item removed and stops its reminders.

**Photos**
- Phones shrink photos before uploading. In testing, a 926 KB, 4000px photo went up as 69 KB, so the hosting's upload limit isn't hit.
- The server turns each photo upright, resizes it to at most 1600px and makes a 400px thumbnail.
- Photos are kept in private storage, which survives updates. They're only shown to people who may see that client, never by direct link.

**Asset settings** (Admin → Asset settings, for management)
- Add, rename, hide or remove asset types and equipment types.
- Add, edit or remove each equipment type's extra fields. A field can be text, a number with a unit, a date, a choice list or yes/no, and can be required.
- Removing a type or field that's already in use only hides it, so nothing recorded is lost.

**Safety**
- Every add, edit, delete and restore of assets, equipment, services and photos goes into the client's history.
- Deleting only hides a record, and it can be restored from the client page.

## Permissions (new "Assets & Equipment" group in the permission matrix)

| Permission | Who has it after the update |
|---|---|
| View Assets & Equipment (`assets.view`) | Management (every role that can edit clients), Salesperson |
| Add Assets & Equipment (`assets.create`) | Management, Salesperson |
| Record Equipment Services (`assets.service`) | Management, Salesperson |
| Edit Assets & Equipment (`assets.edit`) | Management |
| Delete Assets & Equipment (`assets.delete`) | Management |
| Manage Asset Settings (`asset_settings.manage`) | Management |

What someone can see follows the client: a salesperson only sees the assets of their own clients. Restoring deleted records uses the existing "Restore Deleted Clients" permission.

## Update

Install v3.4.0 from System Settings → Updates. There are no manual steps.

## Database, permission and settings changes

Migration `2026_12_08_000000_add_assets_and_equipment`. Every step only adds what is missing:
- new tables `asset_types`, `client_assets`, `equipment_types`, `equipment_fields`, `installed_equipment`, `equipment_services` and `client_photos`;
- the default lists, seeded only when their table is created: 12 asset types, 9 equipment types, and extra fields for filters, breathers, lubricators and oil conditioning units;
- the 6 permissions above, given as shown.

No existing data changes, and running the migration again changes nothing.

## Checked

- Tests:
  - `AssetsEquipmentTest`, 10 tests:
    - salespeople add but can't change anything, and can't reach other people's clients, even by swapping the client in the address;
    - photos are resized, private and permission-checked, and only images are accepted;
    - extra fields are validated per type;
    - replace keeps the history;
    - a "Removed" service and deleted services update the dates;
    - delete, restore and the history log;
    - management adds and removes types and fields, and in-use entries are hidden, not deleted.
  - `AssetsMigrationTest`, 2 tests: a v3.3.0 site gets the tables, lists and access, and running it again changes nothing.
- Full suite on SQLite (88 passed, 2 MySQL-only tests skipped) and MariaDB (90 passed).
- Every new page checked at phone (390px), tablet (820px) and PC (1280px) width, as a salesperson and as an administrator: no sideways scrolling, no broken images and no errors. A real photo upload was done from phone width.

## Changed files

- **New:**
  - the migration;
  - models `AssetType`, `ClientAsset`, `EquipmentType`, `EquipmentField`, `InstalledEquipment`, `EquipmentService`, `ClientPhoto`;
  - `app/Services/PhotoStorage.php`;
  - controllers `ClientAssetController`, `InstalledEquipmentController`, `EquipmentServiceController`, `ClientPhotoController`, `AssetSettingsController`;
  - views `clients/plants/show`, `clients/assets/*`, `clients/equipment/*`, `clients/services/form`, `clients/_photos`, `clients/_photo_script`, `clients/_crumbs`, `clients/_due`, `settings/assets/*`;
  - tests.
- **Changed:**
  - `ClientPlantController` (plant page), `CustomerController` (restore and deleted list), `Concerns/ScopesClientAccess`;
  - `ClientPlant` model;
  - `routes/web.php`;
  - `clients/show.blade.php` (plant links and asset counts);
  - `layouts/app.blade.php` (Asset settings link);
  - `InstallController`;
  - `EveryPageTest`, `ClientHierarchyMigrationTest`.

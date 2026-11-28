# ISO Admin Command Framework v3.3.0

## Client hierarchy (Phase 2)

"Customers" becomes **Clients**, with the structure the business runs on: **Client > Site > Plant**, and contacts on sites and plants. Assets and installed equipment come under plants in Phase 3.

## What's new

**Clients**
- A client holds only the company name, where they are and what they do, because head office is never contacted.
- Existing customers are kept. Their earlier details (customer code, contact person, phone, email, address) are shown read-only under "Earlier details".

**Sites**
- A site is a physical location such as a mine or factory. Each site needs a town and province.
- The street address and GPS pin are optional. "Open map" opens the site in Google Maps.

**Plants**
- A site can have any number of plants.

**Contacts**
- A contact is either **site-wide**, such as a buyer who oversees several plants, or belongs to **one plant**, such as that plant's foreman.
- The person adding a contact picks the role first. The role decides which details are required, and every contact needs at least one of phone, mobile or email.
- A contact who leaves is marked "Left the company" and kept.

**Contact roles** (Admin → Contact roles)
- 12 roles to start: Buyer / Procurement, Engineering Manager, Maintenance Manager, Reliability / Condition Monitoring Engineer, Plant / Maintenance Engineer, Maintenance Planner, Foreman, Artisan / Fitter, Stores / Warehouse, Accounts / Creditors, SHEQ / Safety Officer and Other.
- Each role can be edited or hidden, and new roles can be added.

**Client summary page**
- One card per site, with the location and a map link.
- Site-wide contacts sit at the top of each card, then each plant with its contacts and their roles. Phone numbers and email addresses can be tapped.

**Duplicate warning**
- While someone types a new client's name, similar existing clients are shown.
- Clients the person can't see are counted but never named.

**History**
- Every add, edit, delete and restore of a client, site, plant or contact is recorded, with who did it, when, and the old and new values.
- The history can't be edited.

**Deleting**
- Deleting only hides a record, together with everything under it.
- People with the restore permission can bring it back, from the client page or from the "Deleted" filter on the client list.

## Salespeople (add-only)

There is a new **Salesperson** role (level 30). Salespeople:
- **add** clients, sites, plants and contacts;
- **cannot edit, delete or restore** anything, and never see those buttons. The server refuses them even if the address is typed in directly;
- **only see the clients they added**. Other clients don't exist for them: those addresses show "not found".

When a contact's details change, the salesperson adds a new contact, and a manager marks the old one as left.

## Permissions

| Permission | Who has it after the update |
|---|---|
| View Clients (`clients.view`) | As before |
| Add Clients (`clients.create`) | Everyone who could manage customers, and Salesperson |
| Edit Clients (`clients.edit`) | Everyone who could manage customers |
| Delete Clients (`clients.delete`) | Everyone who could manage customers |
| View All Clients (`clients.view_all`) | Everyone who could manage customers. Without it, people only see their own clients |
| Restore Deleted Clients (`clients.restore`) | System Administrator. Give it to other roles in Permissions if wanted |
| Manage Contact Roles (`contact_roles.manage`) | System Administrator. Give it to other roles in Permissions if wanted |

The old "Manage Customers" (`clients.manage`) is no longer checked. It stays in the list as "Manage Clients (before v3.3.0)".

**Worth checking after the update:** a role that had View Clients but not Manage Customers will now see only the clients its members added. Before, it saw all customers. Give that role "View All Clients" if it should still see every client.

## Addresses

- The menu item "Customers" is now **Clients**, at `/clients`.
- Old `/customers` links redirect to `/clients`.

## Removed

The unused CRM client code from v2.2 (`ClientController` and the old `clients` views) had no routes and pointed to pages that don't exist. The new Clients module replaces it. The `CrmClient*` models stay, because the unused overtime code still refers to them.

## Update

Install v3.3.0 from System Settings → Updates. There are no manual steps.

## Database, permission and settings changes

Migration `2026_12_01_000000_add_client_hierarchy`. Every step only adds what is missing:
- new columns `customers.location` and `customers.industry`;
- new tables `client_sites`, `client_plants`, `client_contacts`, `contact_roles` (seeded with 12 roles when created) and `client_changes`;
- 6 permissions and the Salesperson role;
- the new permissions given to roles that held `clients.manage`.

Existing customer rows aren't changed, and running the migration again changes nothing.

## Checked

- Tests:
  - `ClientHierarchyTest`, 8 tests: salespeople add but can't change anything and only see their own clients; nested records must belong to their client; required fields per role; delete and restore; history; old links; contact role settings.
  - `ClientHierarchyMigrationTest`, 3 tests: a site like the live one keeps every customer and its access, running it again changes nothing, and a fresh install matches.
- Full test suite on SQLite and MariaDB.
- Every new and changed page checked at phone (390px), tablet (820px) and PC (1280px) width, as a salesperson and as an administrator. There is no sideways scrolling and no script errors.

## Changed files

- **New:**
  - `database/migrations/2026_12_01_000000_add_client_hierarchy.php`;
  - models `ClientSite`, `ClientPlant`, `ClientContact`, `ContactRole`, `ClientChange` and `Concerns/RecordsClientChanges`;
  - controllers `ClientSiteController`, `ClientPlantController`, `ClientContactController`, `ContactRoleController` and `Concerns/ScopesClientAccess`;
  - views `resources/views/clients/*` and `resources/views/settings/contact_roles/*`;
  - tests.
- **Changed:**
  - `app/Models/Customer.php`, `app/Http/Controllers/CustomerController.php`;
  - `routes/web.php`;
  - `resources/views/layouts/app.blade.php`;
  - `app/Http/Controllers/DashboardController.php` (shortcut label);
  - `app/Http/Controllers/InstallController.php`;
  - `resources/views/components/icon.blade.php` (new icons);
  - `tests/Feature/EveryPageTest.php`, `AccessControlTest.php`, `LegacyTablesMigrationTest.php`.
- **Removed:**
  - `app/Http/Controllers/ClientController.php`;
  - the old `resources/views/clients/*` and `resources/views/customers/*`.

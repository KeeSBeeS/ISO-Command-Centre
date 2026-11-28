<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v3.3.0: Client > Site > Plant, contacts on sites and plants, contact
 * roles, a change log, and add-only salespeople.
 *
 * The existing `customers` table is the client table; its rows are kept
 * as they are. Every step only adds what is missing.
 */
return new class extends Migration
{
    /** Permissions added in v3.3.0. Keep in step with InstallController::defaultPermissions(). */
    public const PERMISSIONS = [
        ['slug' => 'clients.create', 'name' => 'Add Clients', 'module' => 'Clients', 'description' => 'Add clients, sites, plants and contacts.'],
        ['slug' => 'clients.edit', 'name' => 'Edit Clients', 'module' => 'Clients', 'description' => 'Edit clients, sites, plants and contacts.'],
        ['slug' => 'clients.delete', 'name' => 'Delete Clients', 'module' => 'Clients', 'description' => 'Delete clients, sites, plants and contacts. Deleted records can be restored.'],
        ['slug' => 'clients.restore', 'name' => 'Restore Deleted Clients', 'module' => 'Clients', 'description' => 'See and restore deleted clients, sites, plants and contacts.'],
        ['slug' => 'clients.view_all', 'name' => 'View All Clients', 'module' => 'Clients', 'description' => 'See every client. Without it, people only see the clients they added.'],
        ['slug' => 'contact_roles.manage', 'name' => 'Manage Contact Roles', 'module' => 'Clients', 'description' => 'Edit the contact role list and the fields each role requires.'],
    ];

    public function up(): void
    {
        $this->extendCustomers();
        $this->createContactRoles();
        $this->createSites();
        $this->createPlants();
        $this->createContacts();
        $this->createChangeLog();
        $this->addPermissionsAndSalesperson();
    }

    public function down(): void
    {
        // Rollbacks restore a database backup instead (see CLAUDE.md).
    }

    private function extendCustomers(): void
    {
        if (! Schema::hasTable('customers')) {
            return;
        }

        foreach (['location' => 'where the client is, e.g. Westonaria, Gauteng', 'industry' => 'what the client does'] as $column => $comment) {
            if (! Schema::hasColumn('customers', $column)) {
                Schema::table('customers', fn (Blueprint $table) => $table->string($column)->nullable()->comment($comment));
            }
        }
    }

    private function createContactRoles(): void
    {
        if (Schema::hasTable('contact_roles')) {
            return;
        }

        Schema::create('contact_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('applies_to', 10)->default('both')->comment('site, plant or both');
            $table->text('required_fields')->nullable()->comment('JSON list: surname, job_title, email, phone, mobile');
            $table->boolean('needs_contact_method')->default(true)->comment('phone, mobile or email required');
            $table->unsignedInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $roles = [
            ['Buyer / Procurement', 'buyer', 'site', ['surname', 'email', 'phone']],
            ['Engineering Manager', 'engineering-manager', 'site', ['surname', 'email']],
            ['Maintenance Manager', 'maintenance-manager', 'site', ['surname']],
            ['Reliability / Condition Monitoring Engineer', 'reliability-engineer', 'both', ['surname', 'email']],
            ['Plant / Maintenance Engineer', 'plant-engineer', 'plant', ['surname', 'phone']],
            ['Maintenance Planner', 'maintenance-planner', 'both', ['surname', 'email']],
            ['Foreman (Mechanical / Electrical)', 'foreman', 'plant', ['phone']],
            ['Artisan / Fitter', 'artisan', 'plant', ['phone']],
            ['Stores / Warehouse', 'stores', 'site', ['phone']],
            ['Accounts / Creditors', 'accounts', 'site', ['email']],
            ['SHEQ / Safety Officer', 'sheq', 'site', ['phone']],
            ['Other', 'other', 'both', ['job_title']],
        ];

        foreach ($roles as $i => [$name, $slug, $appliesTo, $required]) {
            DB::table('contact_roles')->insert([
                'name' => $name, 'slug' => $slug, 'applies_to' => $appliesTo,
                'required_fields' => json_encode($required), 'needs_contact_method' => true,
                'sort_order' => ($i + 1) * 10, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createSites(): void
    {
        if (Schema::hasTable('client_sites') || ! Schema::hasTable('customers')) {
            return;
        }

        Schema::create('client_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers', 'id', 'cs_customer_fk')->cascadeOnDelete();
            $table->string('name');
            $table->string('town');
            $table->string('province');
            $table->string('country')->default('South Africa');
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cs_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['customer_id', 'name'], 'cs_customer_name_idx');
        });
    }

    private function createPlants(): void
    {
        if (Schema::hasTable('client_plants') || ! Schema::hasTable('client_sites')) {
            return;
        }

        Schema::create('client_plants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_site_id')->constrained('client_sites', 'id', 'cp_site_fk')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cp_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['client_site_id', 'name'], 'cp_site_name_idx');
        });
    }

    private function createContacts(): void
    {
        if (Schema::hasTable('client_contacts') || ! Schema::hasTable('client_plants')) {
            return;
        }

        Schema::create('client_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_site_id')->constrained('client_sites', 'id', 'cc_site_fk')->cascadeOnDelete();
            $table->foreignId('client_plant_id')->nullable()->comment('empty = site-wide contact')
                ->constrained('client_plants', 'id', 'cc_plant_fk')->cascadeOnDelete();
            $table->foreignId('contact_role_id')->nullable()->constrained('contact_roles', 'id', 'cc_role_fk')->nullOnDelete();
            $table->string('first_name');
            $table->string('surname')->nullable();
            $table->string('job_title')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 60)->nullable();
            $table->string('mobile', 60)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->comment('active or left');
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cc_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['client_site_id', 'client_plant_id'], 'cc_site_plant_idx');
        });
    }

    private function createChangeLog(): void
    {
        if (Schema::hasTable('client_changes')) {
            return;
        }

        Schema::create('client_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable()->index('chg_customer_idx');
            $table->string('subject_type', 20)->comment('client, site, plant or contact');
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label')->nullable();
            $table->string('action', 20)->comment('added, edited, deleted or restored');
            $table->text('changes')->nullable()->comment('JSON: field => [old, new]');
            $table->unsignedBigInteger('user_id')->nullable()->index('chg_user_idx');
            $table->string('user_name')->nullable()->comment('kept if the user is removed');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index('chg_created_idx');
            $table->index(['subject_type', 'subject_id'], 'chg_subject_idx');
        });
    }

    private function addPermissionsAndSalesperson(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        foreach (self::PERMISSIONS as $permission) {
            if (! DB::table('permissions')->where('slug', $permission['slug'])->exists()) {
                DB::table('permissions')->insert($permission + ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        // The old single permission becomes read-only history; group both under Clients.
        DB::table('permissions')->where('slug', 'clients.view')
            ->update(['name' => 'View Clients', 'module' => 'Clients', 'description' => 'Open the Clients menu and the clients this person may see.']);
        DB::table('permissions')->where('slug', 'clients.manage')
            ->update(['name' => 'Manage Clients (before v3.3.0)', 'module' => 'Clients', 'description' => 'Replaced in v3.3.0 by Add, Edit and Delete Clients. No longer checked.']);

        // Whoever could manage customers keeps that: add, edit, delete and see all.
        $manageId = DB::table('permissions')->where('slug', 'clients.manage')->value('id');
        $newIds = DB::table('permissions')->whereIn('slug', ['clients.create', 'clients.edit', 'clients.delete', 'clients.view_all'])->pluck('id');
        if ($manageId) {
            foreach (DB::table('permission_role')->where('permission_id', $manageId)->pluck('role_id') as $roleId) {
                $this->grant($roleId, $newIds);
            }
        }

        // The System Administrator holds everything.
        $adminRole = DB::table('roles')->where('slug', 'system-administrator')->value('id');
        if ($adminRole) {
            $this->grant($adminRole, DB::table('permissions')->whereIn('slug', array_column(self::PERMISSIONS, 'slug'))->pluck('id'));
        }

        // Add-only salespeople.
        if (! DB::table('roles')->where('slug', 'salesperson')->exists()) {
            $salesId = DB::table('roles')->insertGetId([
                'name' => 'Salesperson', 'slug' => 'salesperson', 'level' => 30, 'is_system' => true,
                'description' => 'Adds clients, sites, plants and contacts. Cannot edit or delete, and only sees their own clients.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->grant($salesId, DB::table('permissions')->whereIn('slug', ['dashboard.view', 'profile.view', 'clients.view', 'clients.create'])->pluck('id'));
        }
    }

    private function grant(int $roleId, iterable $permissionIds): void
    {
        $timestamps = Schema::hasColumn('permission_role', 'created_at');
        foreach ($permissionIds as $permissionId) {
            if (! DB::table('permission_role')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists()) {
                DB::table('permission_role')->insert(['role_id' => $roleId, 'permission_id' => $permissionId]
                    + ($timestamps ? ['created_at' => now(), 'updated_at' => now()] : []));
            }
        }
    }
};

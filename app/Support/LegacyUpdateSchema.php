<?php

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Everything the old /updates/vX-Y-Z pages add on top of /install, so a
 * fresh install is complete without running those pages (v3.2.0).
 *
 * Used by the 2026_11_28_000000 migration and by InstallController, so it
 * works whichever runs first. Sites that already ran the pages (the live
 * site) have all of this: every step only adds what is missing and never
 * changes existing rows. Role grants and default settings are only written
 * where this class itself created the permissions or tables, as the update
 * pages would have.
 *
 * Plain Laravel only: migrations from older releases may call it.
 */
class LegacyUpdateSchema
{
    public static function ensure(): void
    {
        $schema = new self;
        $schema->createTables();
        $schema->addColumns();
        $schema->grantNewPermissions($schema->addPermissions());
    }

    private function createTables(): void
    {
        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->string('group')->default('Core')->index();
                $table->string('label');
                $table->text('value')->nullable();
                $table->string('type')->default('text');
                $table->text('options')->nullable();
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(10);
                $table->boolean('is_core')->default(true);
                $table->timestamps();
            });
            $this->seedSettings();
        }

        if (! Schema::hasTable('public_holidays')) {
            Schema::create('public_holidays', function (Blueprint $table) {
                $table->id();
                $table->date('holiday_date')->unique();
                $table->string('name');
                $table->string('country_code', 2)->default('ZA')->index();
                $table->boolean('is_company_closed')->default(true)->index();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
            $this->seedPublicHolidays();
        }

        if (! Schema::hasTable('leave_requests') && Schema::hasTable('leave_types')) {
            Schema::create('leave_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users', 'id', 'lr_user_fk')->cascadeOnDelete();
                $table->foreignId('leave_type_id')->nullable()->constrained('leave_types', 'id', 'lr_type_fk')->nullOnDelete();
                $table->date('start_date')->index();
                $table->date('end_date')->index();
                $table->decimal('total_days', 8, 2)->default(1);
                $table->string('status')->default('pending')->index();
                $table->boolean('is_deductible')->default(true)->index();
                $table->text('reason')->nullable();
                $table->text('manager_notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users', 'id', 'lr_reviewer_fk')->nullOnDelete();
                $table->dateTime('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'start_date', 'end_date']);
            });
        }

        if (! Schema::hasTable('quick_action_preferences')) {
            Schema::create('quick_action_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users', 'id', 'qap_user_fk')->cascadeOnDelete();
                $table->string('action_key');
                $table->unsignedInteger('sort_order')->default(10);
                $table->boolean('is_visible')->default(true);
                $table->timestamps();
                $table->unique(['user_id', 'action_key']);
                $table->index(['user_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('vehicle_tracking_snapshots') && Schema::hasTable('vehicles')) {
            Schema::create('vehicle_tracking_snapshots', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vehicle_id')->nullable()->constrained('vehicles', 'id', 'vts_vehicle_fk')->nullOnDelete();
                $table->string('provider')->default('cartrack')->index();
                $table->string('provider_vehicle_id')->nullable()->index();
                $table->string('registration_number')->nullable()->index();
                $table->dateTime('recorded_at')->nullable()->index();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->decimal('speed', 8, 2)->nullable();
                $table->unsignedInteger('odometer')->nullable()->index();
                $table->boolean('ignition')->nullable();
                $table->string('status')->nullable()->index();
                $table->string('address', 700)->nullable();
                $table->longText('raw_payload')->nullable();
                $table->timestamps();
                $table->index(['vehicle_id', 'recorded_at']);
            });
        }

        if (! Schema::hasTable('customers')) {
            Schema::create('customers', function (Blueprint $table) {
                $table->id();
                $table->string('company_name');
                $table->string('customer_code')->nullable()->unique();
                $table->string('contact_person')->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 80)->nullable();
                $table->text('address')->nullable();
                $table->string('status', 40)->default('active')->index();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'cust_creator_fk')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
                $table->index('company_name');
            });
        }
    }

    private function addColumns(): void
    {
        $this->addMissing('attendance_days', [
            'is_late' => fn (Blueprint $t) => $t->boolean('is_late')->default(false)->index(),
            'late_minutes' => fn (Blueprint $t) => $t->unsignedInteger('late_minutes')->default(0),
            'is_public_holiday' => fn (Blueprint $t) => $t->boolean('is_public_holiday')->default(false)->index(),
            'public_holiday_name' => fn (Blueprint $t) => $t->string('public_holiday_name')->nullable(),
        ]);

        $this->addMissing('vehicles', [
            'tracking_provider' => fn (Blueprint $t) => $t->string('tracking_provider')->nullable()->index(),
            'cartrack_vehicle_id' => fn (Blueprint $t) => $t->string('cartrack_vehicle_id')->nullable()->index(),
            'cartrack_registration' => fn (Blueprint $t) => $t->string('cartrack_registration')->nullable()->index(),
            'cartrack_external_key' => fn (Blueprint $t) => $t->string('cartrack_external_key')->nullable(),
            'tracking_last_sync_at' => fn (Blueprint $t) => $t->dateTime('tracking_last_sync_at')->nullable()->index(),
            'tracking_last_status' => fn (Blueprint $t) => $t->string('tracking_last_status')->nullable()->index(),
            'tracking_last_latitude' => fn (Blueprint $t) => $t->decimal('tracking_last_latitude', 10, 7)->nullable(),
            'tracking_last_longitude' => fn (Blueprint $t) => $t->decimal('tracking_last_longitude', 10, 7)->nullable(),
            'tracking_last_address' => fn (Blueprint $t) => $t->string('tracking_last_address', 700)->nullable(),
            'tracking_last_speed' => fn (Blueprint $t) => $t->decimal('tracking_last_speed', 8, 2)->nullable(),
            'tracking_last_ignition' => fn (Blueprint $t) => $t->boolean('tracking_last_ignition')->nullable(),
            'tracking_last_odometer' => fn (Blueprint $t) => $t->unsignedInteger('tracking_last_odometer')->nullable()->index(),
            'tracking_raw_payload' => fn (Blueprint $t) => $t->longText('tracking_raw_payload')->nullable(),
        ]);
    }

    /** @param array<string, callable(Blueprint): mixed> $columns */
    private function addMissing(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column => $define) {
            if (! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $define($t));
            }
        }
    }

    /** @return array<string> slugs this migration inserted */
    private function addPermissions(): array
    {
        if (! Schema::hasTable('permissions')) {
            return [];
        }

        $inserted = [];
        foreach ($this->permissions() as $permission) {
            if (! DB::table('permissions')->where('slug', $permission['slug'])->exists()) {
                DB::table('permissions')->insert($permission + ['created_at' => now(), 'updated_at' => now()]);
                $inserted[] = $permission['slug'];
            }
        }

        return $inserted;
    }

    /**
     * A site that lacked these permissions never ran the update pages, so its
     * default roles get what those pages gave them. Existing sites get nothing.
     */
    private function grantNewPermissions(array $newPermissions): void
    {
        if ($newPermissions === [] || ! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        $grants = ['system-administrator' => array_column($this->permissions(), 'slug')] + $this->roleGrants();

        foreach ($grants as $roleSlug => $slugs) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if (! $roleId) {
                continue;
            }

            foreach (DB::table('permissions')->whereIn('slug', $slugs)->pluck('id') as $permissionId) {
                $exists = DB::table('permission_role')->where('role_id', $roleId)->where('permission_id', $permissionId)->exists();
                if (! $exists) {
                    DB::table('permission_role')->insert(array_merge(
                        ['role_id' => $roleId, 'permission_id' => $permissionId],
                        Schema::hasColumn('permission_role', 'created_at') ? ['created_at' => now(), 'updated_at' => now()] : []
                    ));
                }
            }
        }
    }

    private function seedSettings(): void
    {
        $rows = [
            [
                'key' => 'platform_version', 'group' => 'Identity', 'label' => 'Platform Version',
                'value' => ltrim((string) config('iso.version', ''), 'v') ?: null, 'type' => 'text', 'sort_order' => 5,
                'description' => 'Current ISO Admin Command Framework package version.',
            ],
            [
                'key' => 'cartrack_cron_key', 'group' => 'Vehicle Tracking API', 'label' => 'Vehicle Tracking Cron Key',
                'value' => Str::random(48), 'type' => 'text', 'sort_order' => 100,
                'description' => 'Secret key used by the shared-hosting cron URL for Cartrack sync.',
            ],
        ];

        foreach ($this->defaultSettings() as [$key, $group, $label, $value, $type, $sortOrder, $description]) {
            $rows[] = ['key' => $key, 'group' => $group, 'label' => $label, 'value' => $value, 'type' => $type, 'sort_order' => $sortOrder, 'description' => $description];
        }

        foreach ($rows as $row) {
            DB::table('system_settings')->insertOrIgnore($row + ['options' => null, 'is_core' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function seedPublicHolidays(): void
    {
        foreach ($this->publicHolidays() as [$date, $name, $notes]) {
            DB::table('public_holidays')->insertOrIgnore([
                'holiday_date' => $date, 'name' => $name, 'country_code' => 'ZA', 'is_company_closed' => true,
                'notes' => $notes, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Permissions the update pages create. Keep in step with InstallController::defaultPermissions(). */
    public function permissions(): array
    {
        return [
            ['slug' => 'attendance.late.view', 'name' => 'View Late Attendance', 'module' => 'Attendance', 'description' => 'View late clock-in summaries across employees and employee profiles.'],
            ['slug' => 'calendar.reminders.view', 'name' => 'View Calendar Reminder Centre', 'module' => 'Calendar', 'description' => 'View the central reminder calendar combining leave, public holidays, attendance, documents, vehicle service and tracking reminders.'],
            ['slug' => 'calendar.view', 'name' => 'View Calendar', 'module' => 'Calendar', 'description' => 'View the company leave calendar.'],
            ['slug' => 'core_settings.manage', 'name' => 'Manage Core Settings', 'module' => 'System Settings', 'description' => 'Edit protected platform-level settings. System Administrator only.'],
            ['slug' => 'core_settings.view', 'name' => 'View Core Settings', 'module' => 'System Settings', 'description' => 'View protected platform-level settings. System Administrator only.'],
            ['slug' => 'dashboard.quick_actions.manage', 'name' => 'Manage Dashboard Quick Actions', 'module' => 'Dashboard', 'description' => 'Edit the shortcuts shown inside the homepage Quick Actions widget.'],
            ['slug' => 'google_api_settings.manage', 'name' => 'Manage Google API Settings', 'module' => 'System Settings', 'description' => 'Manage Google Maps API key and map defaults.'],
            ['slug' => 'google_api_settings.view', 'name' => 'View Google API Settings', 'module' => 'System Settings', 'description' => 'View Google API settings for map integrations.'],
            ['slug' => 'leave.create', 'name' => 'Request Leave', 'module' => 'Leave', 'description' => 'Submit leave requests. Managers can capture leave on behalf of employees.'],
            ['slug' => 'leave.manage', 'name' => 'Manage Leave', 'module' => 'Leave', 'description' => 'Approve, decline, cancel and manage leave requests.'],
            ['slug' => 'leave.view', 'name' => 'View Leave', 'module' => 'Leave', 'description' => 'View leave requests. Employees see own leave; managers/directors see all.'],
            ['slug' => 'public_holidays.view', 'name' => 'View Public Holidays', 'module' => 'Calendar', 'description' => 'View company public holidays on the calendar and attendance exclusions.'],
            ['slug' => 'vehicle_tracking.link', 'name' => 'Link Vehicle Tracking IDs', 'module' => 'Vehicle Tracking', 'description' => 'Link local vehicles to Cartrack vehicle identifiers.'],
            ['slug' => 'vehicle_tracking.settings.manage', 'name' => 'Manage Vehicle Tracking Settings', 'module' => 'System Settings', 'description' => 'Edit Cartrack integration settings and API credentials. System Administrator only.'],
            ['slug' => 'vehicle_tracking.settings.view', 'name' => 'View Vehicle Tracking Settings', 'module' => 'System Settings', 'description' => 'View Cartrack integration settings. System Administrator only.'],
            ['slug' => 'vehicle_tracking.sync', 'name' => 'Sync Vehicle Tracking', 'module' => 'Vehicle Tracking', 'description' => 'Run a manual vehicle tracking API sync.'],
            ['slug' => 'vehicle_tracking.view', 'name' => 'View Vehicle Tracking', 'module' => 'Vehicle Tracking', 'description' => 'View latest vehicle tracking status and synced Cartrack data.'],
        ];
    }

    /** What the update pages gave the default roles, besides System Administrator (everything). */
    private function roleGrants(): array
    {
        return [
            'director' => ['attendance.late.view', 'calendar.reminders.view', 'calendar.view', 'dashboard.quick_actions.manage', 'leave.create', 'leave.manage', 'leave.view', 'public_holidays.view', 'vehicle_tracking.link', 'vehicle_tracking.sync', 'vehicle_tracking.view'],
            'manager' => ['attendance.late.view', 'calendar.reminders.view', 'calendar.view', 'dashboard.quick_actions.manage', 'leave.create', 'leave.manage', 'leave.view', 'public_holidays.view', 'vehicle_tracking.link', 'vehicle_tracking.sync', 'vehicle_tracking.view'],
            'employee' => ['attendance.view', 'calendar.view', 'leave.create', 'leave.view', 'public_holidays.view'],
        ];
    }

    /** Default settings rows: key, group, label, value, type, sort order, description. */
    private function defaultSettings(): array
    {
        return [
            ['platform_name', 'Identity', 'Platform Name', 'ISO Admin', 'text', 10, 'Display name used for the internal command platform.'],
            ['company_name', 'Identity', 'Company Name', 'ISO-Reliability Partners', 'text', 20, 'Main company name shown in system references.'],
            ['platform_domain', 'Identity', 'Platform Domain', 'https://isoadmin.co.za', 'url', 30, 'Primary platform URL.'],
            ['timezone', 'Identity', 'Default Timezone', 'Africa/Johannesburg', 'text', 40, 'Timezone used for reminders, imports and operational dates.'],
            ['default_notification_email', 'Notifications', 'Default Notification Email', 'cc@isoadmin.co.za', 'email', 10, 'Default recipient for system reminders where no module-specific email is configured.'],
            ['support_email', 'Notifications', 'Support Email', 'cc@isoadmin.co.za', 'email', 20, 'Internal support/admin mailbox for platform issues.'],
            ['attendance_import_email', 'Attendance', 'Attendance Import Email', 'cc@isoadmin.co.za', 'email', 10, 'Mailbox expected to receive attendance CSV exports.'],
            ['delete_processed_attendance_email', 'Attendance', 'Delete Processed Attendance Emails', '1', 'boolean', 20, 'Deletes processed source emails after successful attendance import.'],
            ['default_document_reminder_days', 'Documents', 'Default Employee Document Reminder Days', '30', 'integer', 10, 'Default advance warning period for employee documents with expiry dates.'],
            ['document_reminder_email', 'Documents', 'Document Reminder Email', 'cc@isoadmin.co.za', 'email', 20, 'Recipient for employee document expiry summaries.'],
            ['default_vehicle_document_reminder_days', 'Vehicles', 'Default Vehicle Document Reminder Days', '30', 'integer', 10, 'Default advance warning for NATIS, license disk and other vehicle documents.'],
            ['default_vehicle_service_reminder_km', 'Vehicles', 'Default Vehicle Service Reminder KM', '1000', 'integer', 20, 'Default distance before service due where the vehicle reminder should appear.'],
            ['force_first_login_password_change', 'Security', 'Force First Login Password Change', '1', 'boolean', 10, 'Keeps the first-login password-change workflow enabled for new users.'],
            ['allow_user_dashboard_customisation', 'Security', 'Allow Dashboard Customisation', '1', 'boolean', 20, 'Allows users with permission to arrange and resize dashboard widgets.'],
            ['cartrack_enabled', 'Vehicle Tracking API', 'Enable Cartrack Integration', '0', 'boolean', 10, 'Enables API-based vehicle tracking sync from Cartrack.'],
            ['cartrack_region', 'Vehicle Tracking API', 'Cartrack Region Code', 'za', 'text', 20, 'South Africa uses za. The API base URL must match the Cartrack account region.'],
            ['cartrack_base_url', 'Vehicle Tracking API', 'Cartrack API Base URL', 'https://fleetapi-za.cartrack.com', 'url', 30, 'Example for South Africa: https://fleetapi-za.cartrack.com. Do not include /rest/vehicles.'],
            ['cartrack_username', 'Vehicle Tracking API', 'Cartrack API Username', null, 'text', 40, 'Fleetweb/API username supplied by Cartrack.'],
            ['cartrack_password', 'Vehicle Tracking API', 'Cartrack API Password', null, 'password', 50, 'Generated API password from Fleetweb API Settings. Stored server-side only.'],
            ['cartrack_timeout_seconds', 'Vehicle Tracking API', 'API Timeout Seconds', '20', 'integer', 60, 'Timeout for API requests. Keep low on shared hosting.'],
            ['cartrack_sync_odometer', 'Vehicle Tracking API', 'Sync Odometer From Tracking', '1', 'boolean', 70, 'Updates vehicle ODO when Cartrack reports a higher odometer reading.'],
            ['cartrack_sync_location', 'Vehicle Tracking API', 'Sync Location Data', '1', 'boolean', 80, 'Stores latest latitude, longitude, speed, address and ignition where available.'],
            ['cartrack_sync_status', 'Vehicle Tracking API', 'Sync Vehicle Status', '1', 'boolean', 90, 'Stores the latest Cartrack status where available.'],
            ['attendance_clock_in_cutoff', 'Attendance', 'Attendance Clock-in Cut-off', '09:00', 'time', 30, 'Clock-in records after this time are marked late. Current importer rule uses 09:00.'],
            ['attendance_ignore_public_holidays', 'Attendance', 'Exclude Public Holidays From Attendance', '1', 'boolean', 40, 'Company is closed on public holidays, so attendance records on these dates are kept for audit but excluded from normal late tracking.'],
            ['cartrack_last_sync_at', 'Vehicle Tracking', 'Cartrack Last Sync At', null, 'text', 90, 'Last time a Cartrack sync completed or attempted.'],
            ['cartrack_last_sync_message', 'Vehicle Tracking', 'Cartrack Last Sync Message', null, 'text', 90, 'Latest Cartrack sync diagnostic message.'],
            ['google_maps_enabled', 'Google API', 'Enable Google Maps', '0', 'boolean', 10, 'Enable Google Maps on authenticated vehicle tracking pages.'],
            ['google_maps_api_key', 'Google API', 'Google Maps API Key', null, 'text', 20, 'Browser API key for the Maps JavaScript API. Restrict this key to isoadmin.co.za in Google Cloud.'],
            ['google_maps_map_id', 'Google API', 'Google Map ID', null, 'text', 30, 'Optional Google Map ID. When supplied, Advanced Markers are used.'],
            ['google_maps_default_latitude', 'Google API', 'Default Map Latitude', '-26.204103', 'text', 40, 'Default map centre latitude used when no vehicle coordinates are available.'],
            ['google_maps_default_longitude', 'Google API', 'Default Map Longitude', '28.047305', 'text', 50, 'Default map centre longitude used when no vehicle coordinates are available.'],
            ['google_maps_default_zoom', 'Google API', 'Default Map Zoom', '7', 'integer', 60, 'Default Google Maps zoom level.'],
        ];
    }

    /** South African public holidays the v2.6.2 update seeded. */
    private function publicHolidays(): array
    {
        return [
            ['2026-01-01', 'New Year’s Day', 'Official South African public holiday.'],
            ['2026-03-21', 'Human Rights Day', 'Official South African public holiday.'],
            ['2026-04-03', 'Good Friday', 'Official South African public holiday.'],
            ['2026-04-06', 'Family Day', 'Official South African public holiday.'],
            ['2026-04-27', 'Freedom Day', 'Official South African public holiday.'],
            ['2026-05-01', 'Workers’ Day', 'Official South African public holiday.'],
            ['2026-06-16', 'Youth Day', 'Official South African public holiday.'],
            ['2026-08-09', 'National Women’s Day', 'Official South African public holiday.'],
            ['2026-08-10', 'National Women’s Day observed', 'Observed public holiday because National Women’s Day falls on a Sunday.'],
            ['2026-09-24', 'Heritage Day', 'Official South African public holiday.'],
            ['2026-12-16', 'Day of Reconciliation', 'Official South African public holiday.'],
            ['2026-12-25', 'Christmas Day', 'Official South African public holiday.'],
            ['2026-12-26', 'Day of Goodwill', 'Official South African public holiday.'],
            ['2027-01-01', 'New Year’s Day', 'Official South African public holiday.'],
            ['2027-03-21', 'Human Rights Day', 'Official South African public holiday.'],
            ['2027-03-22', 'Human Rights Day observed', 'Observed public holiday because Human Rights Day falls on a Sunday.'],
            ['2027-03-26', 'Good Friday', 'Official South African public holiday.'],
            ['2027-03-29', 'Family Day', 'Official South African public holiday.'],
            ['2027-04-27', 'Freedom Day', 'Official South African public holiday.'],
            ['2027-05-01', 'Workers’ Day', 'Official South African public holiday.'],
            ['2027-06-16', 'Youth Day', 'Official South African public holiday.'],
            ['2027-08-09', 'National Women’s Day', 'Official South African public holiday.'],
            ['2027-09-24', 'Heritage Day', 'Official South African public holiday.'],
            ['2027-12-16', 'Day of Reconciliation', 'Official South African public holiday.'],
            ['2027-12-25', 'Christmas Day', 'Official South African public holiday.'],
            ['2027-12-26', 'Day of Goodwill', 'Official South African public holiday.'],
        ];
    }
}

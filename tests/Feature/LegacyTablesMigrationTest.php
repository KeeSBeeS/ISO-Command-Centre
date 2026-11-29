<?php

namespace Tests\Feature;

use App\Http\Controllers\InstallController;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\Support\InstallsIsoSchema;
use Tests\Support\UsesTemporaryStorage;
use Tests\TestCase;

/**
 * v3.2.0 migration 2026_11_28_000000: adds what the old update pages add.
 * It must change nothing on a site that ran those pages (the live site),
 * and must complete a fresh install that never ran them.
 */
class LegacyTablesMigrationTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;
    use UsesTemporaryStorage;

    private const MIGRATION = 'database/migrations/2026_11_28_000000_add_tables_from_legacy_update_pages.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTemporaryStorage();
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryStorage();
        parent::tearDown();
    }

    /** Everything the migration could touch, without timestamps. */
    private function snapshot(): array
    {
        $out = [];
        // Laravel 12 lists tables of every database on MySQL; only this site's count.
        $schema = DB::connection()->getDriverName() === 'sqlite' ? 'main' : DB::connection()->getDatabaseName();
        foreach (Schema::getTables(schema: $schema) as $table) {
            $name = $table['name'];
            $out['columns'][$name] = array_map(fn ($c) => [$c['name'], $c['type_name'], $c['nullable'], $c['default']], Schema::getColumns($name));
            $out['indexes'][$name] = array_map(fn ($i) => [$i['columns'], $i['unique']], Schema::getIndexes($name));
        }
        $out['permissions'] = DB::table('permissions')->orderBy('slug')->get(['slug', 'name', 'module', 'description'])->map(fn ($r) => (array) $r)->all();
        foreach (Role::with('permissions')->orderBy('slug')->get() as $role) {
            $out['grants'][$role->slug] = $role->permissions->pluck('slug')->sort()->values()->all();
        }
        $out['settings'] = DB::table('system_settings')->orderBy('key')->get(['key', 'value', 'label', 'group'])->map(fn ($r) => (array) $r)->all();
        $out['holidays'] = DB::table('public_holidays')->orderBy('holiday_date')->pluck('name', 'holiday_date')->all();

        return $out;
    }

    public function test_a_site_that_ran_the_old_update_pages_is_left_exactly_as_it_was(): void
    {
        // Build the database the way the live site was built: the old
        // installer, the earlier migrations, then every update page.
        $installer = new InstallController;
        foreach (['createTables', 'seedPermissionsAndRoles'] as $method) {
            (new ReflectionMethod($installer, $method))->invoke($installer);
        }
        // Only the migrations up to v3.2.0; later releases add their own tables.
        $earlier = array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn ($file) => strcmp(basename($file), basename(self::MIGRATION)) < 0
        ));
        $this->artisan('migrate', ['--force' => true, '--path' => $earlier, '--realpath' => true]);
        file_put_contents(storage_path('app/isoadmin_installed.lock'), 'test');

        $admin = $this->userWithRole('system-administrator');
        foreach (Route::getRoutes() as $route) {
            if (in_array('POST', $route->methods(), true) && preg_match('#^updates/v[0-9-]+$#', $route->uri())) {
                $this->actingAs($admin)->post('/'.$route->uri());
            }
        }
        $before = $this->snapshot();

        // The update to v3.2.0 runs the new migration; run it once more too.
        $this->artisan('migrate', ['--force' => true, '--path' => [base_path(self::MIGRATION)], '--realpath' => true]);
        $this->assertSame($before, $this->snapshot());

        (require base_path(self::MIGRATION))->up();
        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_fresh_install_matches_a_site_that_ran_the_update_pages(): void
    {
        $this->installIsoSchema();

        foreach (['system_settings', 'public_holidays', 'leave_requests', 'quick_action_preferences', 'vehicle_tracking_snapshots', 'customers'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table is missing.");
        }
        $this->assertTrue(Schema::hasColumn('attendance_days', 'is_late'));
        $this->assertTrue(Schema::hasColumn('vehicles', 'cartrack_vehicle_id'));
        $this->assertGreaterThan(30, DB::table('system_settings')->count());
        $this->assertNotSame('change-this-key', DB::table('system_settings')->where('key', 'cartrack_cron_key')->value('value'));
        $this->assertSame(26, DB::table('public_holidays')->count());

        // Every permission a route checks exists, so roles can be given it.
        preg_match_all("/CheckPermission::class \\. ':([a-z_.]+)'/", file_get_contents(base_path('routes/web.php')), $matches);
        $missing = array_diff(array_unique($matches[1]), DB::table('permissions')->pluck('slug')->all());
        $this->assertSame([], array_values($missing), 'Permissions used by routes but not created.');

        $employee = Role::where('slug', 'employee')->first()->permissions->pluck('slug');
        $this->assertTrue($employee->contains('leave.create'));
        $manager = Role::where('slug', 'manager')->first()->permissions->pluck('slug');
        $this->assertTrue($manager->contains('leave.manage'));
    }

    public function test_the_main_pages_work_on_a_fresh_install(): void
    {
        $this->installIsoSchema();
        $admin = $this->userWithRole('system-administrator');

        foreach (['/', '/attendance', '/leave', '/leave/create', '/calendar', '/clients', '/vehicles', '/vehicle-tracking',
            '/settings/core', '/settings/google-api', '/settings/vehicle-tracking', '/dashboard/quick-actions'] as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }

        $employee = $this->userWithRole('employee');
        $this->actingAs($employee)->get('/leave/create')->assertOk();
    }

    public function test_the_install_page_builds_a_complete_site_even_after_migrate_ran_first(): void
    {
        // RefreshDatabase has already run every migration on an empty
        // database, before /install created its tables.
        $this->assertFalse(Schema::hasTable('leave_types'));

        $this->post('/install', [
            'installer_key' => substr(hash('sha256', config('app.key').'|isoadmin'), 0, 24),
            'name' => 'Owner', 'email' => 'owner@example.com',
            'password' => 'a-long-password', 'password_confirmation' => 'a-long-password',
        ])->assertRedirect('/login');

        $this->assertTrue(Schema::hasTable('leave_requests'));
        $this->assertTrue(Schema::hasTable('vehicle_tracking_snapshots'));
        $owner = User::where('email', 'owner@example.com')->first();
        $this->actingAs($owner)->get('/leave')->assertOk();
        $this->actingAs($owner)->get('/vehicle-tracking')->assertOk();
    }

    public function test_a_site_installed_without_the_update_pages_gets_their_role_grants(): void
    {
        // An older install that never ran the update pages: the permissions
        // are missing, so the migration adds them and the default grants.
        $installer = new InstallController;
        foreach (['createTables', 'seedPermissionsAndRoles'] as $method) {
            (new ReflectionMethod($installer, $method))->invoke($installer);
        }
        DB::table('permissions')->whereIn('slug', ['leave.view', 'leave.create', 'calendar.view'])->delete();

        (require base_path(self::MIGRATION))->up();

        $employee = Role::where('slug', 'employee')->first()->permissions->pluck('slug');
        $this->assertTrue($employee->contains('leave.view'));
        $this->assertTrue($employee->contains('calendar.view'));
    }
}

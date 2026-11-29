<?php

namespace Tests\Feature;

use App\Http\Controllers\InstallController;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\Support\InstallsIsoSchema;
use Tests\Support\UsesTemporaryStorage;
use Tests\TestCase;

/**
 * v3.3.0 migration 2026_12_01_000000 on a site like the live one: existing
 * customers are kept, whoever managed customers keeps that, and running it
 * again changes nothing.
 */
class ClientHierarchyMigrationTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;
    use UsesTemporaryStorage;

    private const MIGRATION = 'database/migrations/2026_12_01_000000_add_client_hierarchy.php';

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

    /** Builds a v3.2.0 site the way the live one was built, without this migration. */
    private function buildLiveLikeSite(): void
    {
        // The installer from before v3.3.0 had no client permissions or Salesperson.
        $installer = new InstallController;
        foreach (['createTables', 'seedPermissionsAndRoles'] as $method) {
            (new ReflectionMethod($installer, $method))->invoke($installer);
        }
        DB::table('permissions')->whereIn('slug', ['clients.create', 'clients.edit', 'clients.delete', 'clients.restore', 'clients.view_all', 'contact_roles.manage'])->delete();
        DB::table('permissions')->where('slug', 'like', 'asset%')->delete();
        DB::table('permissions')->where('slug', 'like', 'oil.%')->delete();
        DB::table('roles')->where('slug', 'salesperson')->delete();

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

        // RefreshDatabase already ran this migration on the empty database
        // before the installer; forget that, so it runs as on the live site.
        // Later releases' tables (v3.4.0 onwards) go first: they point at these.
        foreach (['oil_sample_values', 'oil_samples', 'oil_sample_points', 'oil_limits', 'oil_applications', 'client_photos', 'equipment_services', 'installed_equipment', 'equipment_fields', 'equipment_types', 'client_assets', 'asset_types',
            'client_changes', 'client_contacts', 'client_plants', 'client_sites', 'contact_roles'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['location', 'industry'] as $column) {
            if (Schema::hasColumn('customers', $column)) {
                Schema::table('customers', fn ($table) => $table->dropColumn($column));
            }
        }

        DB::table('customers')->insert([
            ['company_name' => 'DRD Gold', 'contact_person' => 'Mr Smith', 'phone' => '011 000 0000', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['company_name' => 'Exxaro', 'contact_person' => null, 'phone' => null, 'status' => 'inactive', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function runMigration(): void
    {
        (require base_path(self::MIGRATION))->up();
    }

    private function snapshot(): array
    {
        $out = [];
        // Laravel 12 lists tables of every database on MySQL; only this site's count.
        $schema = DB::connection()->getDriverName() === 'sqlite' ? 'main' : DB::connection()->getDatabaseName();
        foreach (Schema::getTables(schema: $schema) as $table) {
            $out['columns'][$table['name']] = array_column(Schema::getColumns($table['name']), 'name');
        }
        foreach (Role::with('permissions')->orderBy('slug')->get() as $role) {
            $out['grants'][$role->slug] = $role->permissions->pluck('slug')->sort()->values()->all();
        }
        $out['permissions'] = DB::table('permissions')->orderBy('slug')->get(['slug', 'name', 'module'])->map(fn ($r) => (array) $r)->all();
        $out['customers'] = DB::table('customers')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $out['contact_roles'] = DB::table('contact_roles')->orderBy('id')->pluck('slug')->all();

        return $out;
    }

    public function test_existing_customers_and_access_are_kept(): void
    {
        $this->buildLiveLikeSite();
        $customersBefore = DB::table('customers')->orderBy('id')->get(['id', 'company_name', 'contact_person', 'phone', 'status'])->map(fn ($r) => (array) $r)->all();

        $this->runMigration();

        $this->assertSame($customersBefore, DB::table('customers')->orderBy('id')->get(['id', 'company_name', 'contact_person', 'phone', 'status'])->map(fn ($r) => (array) $r)->all());
        $this->assertTrue(Schema::hasColumn('customers', 'location'));
        foreach (['client_sites', 'client_plants', 'client_contacts', 'contact_roles', 'client_changes'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table is missing.");
        }
        $this->assertSame(12, DB::table('contact_roles')->count());

        $grants = fn (string $role) => Role::where('slug', $role)->first()->permissions->pluck('slug');
        foreach (['manager', 'director'] as $role) {
            foreach (['clients.create', 'clients.edit', 'clients.delete', 'clients.view_all'] as $permission) {
                $this->assertTrue($grants($role)->contains($permission), "$role lost $permission.");
            }
        }
        $this->assertTrue($grants('system-administrator')->contains('clients.restore'));
        $this->assertEqualsCanonicalizing(['dashboard.view', 'profile.view', 'clients.view', 'clients.create'], $grants('salesperson')->all());
        $this->assertSame(30, (int) Role::where('slug', 'salesperson')->value('level'));
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->buildLiveLikeSite();
        $this->runMigration();
        $after = $this->snapshot();

        $this->runMigration();

        $this->assertSame($after, $this->snapshot());
    }

    public function test_a_fresh_install_has_the_same_access(): void
    {
        $this->installIsoSchema();

        $sales = Role::where('slug', 'salesperson')->first();
        $this->assertNotNull($sales);
        $this->assertEqualsCanonicalizing(['dashboard.view', 'profile.view', 'clients.view', 'clients.create', 'assets.view', 'assets.create', 'assets.service', 'oil.view', 'oil.create'], $sales->permissions->pluck('slug')->all());
        $manager = Role::where('slug', 'manager')->first()->permissions->pluck('slug');
        $this->assertTrue($manager->contains('clients.view_all'));
        $this->assertFalse($manager->contains('clients.restore'));
        $this->assertSame(12, DB::table('contact_roles')->count());
    }
}

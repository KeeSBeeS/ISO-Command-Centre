<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/**
 * v3.4.0 migration 2026_12_08_000000 on a v3.3.0 site: management gets the
 * asset permissions, salespeople view and add, clients are untouched, and
 * running it again changes nothing.
 */
class AssetsMigrationTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_08_000000_add_assets_and_equipment.php';

    private const TABLES = ['client_photos', 'equipment_services', 'installed_equipment', 'equipment_fields', 'equipment_types', 'client_assets', 'asset_types'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/iso-test-'.bin2hex(random_bytes(4)));
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            mkdir(storage_path($dir), 0755, true);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg(storage_path()));
        parent::tearDown();
    }

    /** A v3.3.0 site: everything up to the client hierarchy, nothing of v3.4.0. */
    private function buildV330Site(): void
    {
        $this->installIsoSchema();
        // v3.5.0 tables point at these, so they go first.
        foreach (array_merge(['oil_sample_values', 'oil_samples', 'oil_sample_points', 'oil_limits', 'oil_applications'], self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('permissions')->where('slug', 'like', 'asset%')->delete();
        DB::table('permissions')->where('slug', 'like', 'oil.%')->delete();
        DB::table('customers')->insert(['company_name' => 'DRD Gold', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        // A custom role that can edit clients counts as management too.
        $custom = DB::table('roles')->insertGetId(['name' => 'Sales Manager', 'slug' => 'sales-manager', 'level' => 60, 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => $custom, 'permission_id' => DB::table('permissions')->where('slug', 'clients.edit')->value('id')]);
    }

    private function runMigration(): void
    {
        (require base_path(self::MIGRATION))->up();
    }

    private function grants(string $role): array
    {
        return Role::where('slug', $role)->first()->permissions()->pluck('slug')->sort()->values()->all();
    }

    public function test_it_adds_the_tables_lists_and_access(): void
    {
        $this->buildV330Site();
        $this->runMigration();

        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table is missing.");
        }
        $this->assertSame(12, DB::table('asset_types')->count());
        $this->assertSame(9, DB::table('equipment_types')->count());
        $this->assertGreaterThan(10, DB::table('equipment_fields')->count());
        $this->assertSame(1, DB::table('customers')->count());

        $all = ['asset_settings.manage', 'assets.create', 'assets.delete', 'assets.edit', 'assets.service', 'assets.view'];
        foreach (['manager', 'director', 'sales-manager', 'system-administrator'] as $role) {
            $this->assertSame($all, array_values(array_intersect($this->grants($role), $all)), "$role is missing asset permissions.");
        }
        $sales = array_values(array_filter($this->grants('salesperson'), fn ($p) => str_starts_with($p, 'asset')));
        $this->assertSame(['assets.create', 'assets.service', 'assets.view'], $sales);
        $this->assertSame([], array_values(array_filter($this->grants('employee'), fn ($p) => str_starts_with($p, 'asset'))));
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->buildV330Site();
        $this->runMigration();
        $snapshot = fn () => [
            DB::table('permission_role')->orderBy('role_id')->orderBy('permission_id')->get(['role_id', 'permission_id'])->map(fn ($r) => (array) $r)->all(),
            DB::table('asset_types')->pluck('slug')->all(),
            DB::table('equipment_fields')->pluck('key')->all(),
        ];
        $before = $snapshot();

        $this->runMigration();

        $this->assertSame($before, $snapshot());
    }
}

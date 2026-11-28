<?php

namespace Tests\Feature;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/** v3.5.0 migration 2026_12_15_000000 on a v3.4.0 site, and run again. */
class OilMigrationTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2026_12_15_000000_add_oil_analysis.php';

    private const TABLES = ['oil_sample_values', 'oil_samples', 'oil_sample_points', 'oil_limits', 'oil_applications'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/iso-test-'.bin2hex(random_bytes(4)));
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            mkdir(storage_path($dir), 0755, true);
        }
        $this->installIsoSchema();
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('permissions')->where('slug', 'like', 'oil.%')->delete();
        $custom = DB::table('roles')->insertGetId(['name' => 'Sales Manager', 'slug' => 'sales-manager', 'level' => 60, 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('permission_role')->insert(['role_id' => $custom, 'permission_id' => DB::table('permissions')->where('slug', 'clients.edit')->value('id')]);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg(storage_path()));
        parent::tearDown();
    }

    private function runMigration(): void
    {
        (require base_path(self::MIGRATION))->up();
    }

    private function oilGrants(string $role): array
    {
        return Role::where('slug', $role)->first()->permissions()->where('slug', 'like', 'oil.%')->pluck('slug')->sort()->values()->all();
    }

    public function test_it_adds_the_tables_limits_and_access(): void
    {
        $this->runMigration();

        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "$table is missing.");
        }
        $this->assertSame(10, DB::table('oil_applications')->count());
        $this->assertSame(60, DB::table('oil_limits')->count());
        $this->assertSame(7, DB::table('oil_limits')->where('application', 'gearbox')->count());

        $all = ['oil.create', 'oil.delete', 'oil.review', 'oil.settings', 'oil.view'];
        foreach (['manager', 'director', 'sales-manager', 'system-administrator'] as $role) {
            $this->assertSame($all, $this->oilGrants($role), "$role is missing oil permissions.");
        }
        $this->assertSame(['oil.create', 'oil.view'], $this->oilGrants('salesperson'));
        $this->assertSame([], $this->oilGrants('employee'));
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->runMigration();
        DB::table('oil_limits')->where('parameter', 'Fe')->where('application', 'gearbox')->update(['caution_max' => 75]);
        $snapshot = fn () => [
            DB::table('permission_role')->orderBy('role_id')->orderBy('permission_id')->get(['role_id', 'permission_id'])->map(fn ($r) => (array) $r)->all(),
            DB::table('oil_limits')->orderBy('id')->get(['application', 'parameter', 'caution_max'])->map(fn ($r) => (array) $r)->all(),
            DB::table('oil_applications')->pluck('code')->all(),
        ];
        $before = $snapshot();

        $this->runMigration();

        $this->assertSame($before, $snapshot(), 'Edited limits must survive the migration running again.');
    }
}

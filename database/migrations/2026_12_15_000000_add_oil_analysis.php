<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v3.5.0: the oil analysis core. Sample points (oil compartments) on assets,
 * readings with one row per measured value, limits per application (from the
 * oil platform), and approved reports.
 *
 * Every step only adds what is missing. Applications and limits are seeded
 * only when their table is created.
 */
return new class extends Migration
{
    /** Permissions added in v3.5.0. Keep in step with InstallController::defaultPermissions(). */
    public const PERMISSIONS = [
        ['slug' => 'oil.view', 'name' => 'View Oil Analysis', 'module' => 'Oil Analysis', 'description' => 'See sample points, readings, trends and reports for the clients this person may see.'],
        ['slug' => 'oil.create', 'name' => 'Add Oil Readings', 'module' => 'Oil Analysis', 'description' => 'Add sample points and oil readings, and send readings for review.'],
        ['slug' => 'oil.review', 'name' => 'Review & Approve Oil Reports', 'module' => 'Oil Analysis', 'description' => 'Correct readings, write the interpretation, approve and reopen reports, and edit sample points.'],
        ['slug' => 'oil.delete', 'name' => 'Delete Oil Readings', 'module' => 'Oil Analysis', 'description' => 'Delete sample points and readings. Deleted records can be restored.'],
        ['slug' => 'oil.settings', 'name' => 'Manage Oil Settings', 'module' => 'Oil Analysis', 'description' => 'Edit limits, applications and the report letterhead.'],
    ];

    public function up(): void
    {
        $this->createApplications();
        $this->createLimits();
        $this->createSamplePoints();
        $this->createSamples();
        $this->createValues();
        $this->addPermissions();
    }

    public function down(): void
    {
        // Rollbacks restore a database backup instead (see CLAUDE.md).
    }

    private function createApplications(): void
    {
        if (Schema::hasTable('oil_applications')) {
            return;
        }

        Schema::create('oil_applications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('label');
            $table->unsignedInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $applications = [
            ['diesel_engine', 'Diesel engine'], ['gas_engine', 'Gas engine'], ['hydraulic', 'Hydraulic system'],
            ['gearbox', 'Gearbox'], ['compressor', 'Compressor'], ['turbine', 'Turbine'], ['transformer', 'Transformer'],
            ['trunnion', 'Trunnion bearing'], ['motor_bearing', 'Motor bearing'], ['other', 'Other'],
        ];
        foreach ($applications as $i => [$code, $label]) {
            DB::table('oil_applications')->insert([
                'code' => $code, 'label' => $label, 'sort_order' => $code === 'other' ? 999 : ($i + 1) * 10,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createLimits(): void
    {
        if (Schema::hasTable('oil_limits')) {
            return;
        }

        Schema::create('oil_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable()->comment('empty = default for everyone; set = override for one client');
            $table->string('application', 40);
            $table->string('parameter', 40)->comment('Fe, Cu, visc40, tbn, water_ppm, ...');
            $table->string('category', 20)->comment('wear_metal, contaminant, additive or fluid_property');
            $table->string('unit', 20)->nullable();
            $table->string('direction', 10)->default('upper')->comment('upper, lower or band');
            $table->decimal('caution_max', 14, 4)->nullable();
            $table->decimal('critical_max', 14, 4)->nullable();
            $table->decimal('caution_min', 14, 4)->nullable();
            $table->decimal('critical_min', 14, 4)->nullable();
            $table->decimal('band_caution_pct', 6, 2)->nullable()->comment('band limits: % away from the new-oil value');
            $table->decimal('band_critical_pct', 6, 2)->nullable();
            $table->string('source')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['application', 'parameter'], 'ol_app_param_idx');
            $table->index('customer_id', 'ol_customer_idx');
        });

        foreach ($this->defaultLimits() as [$application, $parameter, $category, $unit, $direction, $cautionMax, $criticalMax, $cautionMin, $criticalMin, $bandCaution, $bandCritical, $source, $notes]) {
            DB::table('oil_limits')->insert([
                'customer_id' => null, 'application' => $application, 'parameter' => $parameter, 'category' => $category,
                'unit' => $unit, 'direction' => $direction, 'caution_max' => $cautionMax, 'critical_max' => $criticalMax,
                'caution_min' => $cautionMin, 'critical_min' => $criticalMin, 'band_caution_pct' => $bandCaution,
                'band_critical_pct' => $bandCritical, 'source' => $source, 'notes' => $notes,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createSamplePoints(): void
    {
        if (Schema::hasTable('oil_sample_points') || ! Schema::hasTable('client_assets')) {
            return;
        }

        Schema::create('oil_sample_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_asset_id')->constrained('client_assets', 'id', 'osp_asset_fk')->cascadeOnDelete();
            $table->string('name')->comment('the oil compartment, e.g. Main gearbox');
            $table->string('application', 40)->default('other')->comment('oil_applications.code; decides the limits');
            $table->string('oil_brand')->nullable();
            $table->string('oil_product')->nullable();
            $table->unsignedSmallInteger('iso_vg')->nullable()->comment('ISO viscosity grade');
            $table->decimal('reference_visc40', 10, 2)->nullable()->comment('new-oil viscosity at 40 C; ISO VG when empty');
            $table->decimal('reference_visc100', 10, 2)->nullable();
            $table->decimal('capacity_l', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'osp_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createSamples(): void
    {
        if (Schema::hasTable('oil_samples') || ! Schema::hasTable('oil_sample_points')) {
            return;
        }

        Schema::create('oil_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oil_sample_point_id')->constrained('oil_sample_points', 'id', 'os_point_fk')->cascadeOnDelete();
            $table->date('sample_date');
            $table->string('lab_name')->nullable();
            $table->string('lab_sample_no')->nullable();
            $table->decimal('machine_hours', 12, 1)->nullable();
            $table->decimal('oil_hours', 12, 1)->nullable();
            $table->boolean('oil_changed')->default(false);
            $table->string('iso_code', 20)->nullable()->comment('ISO 4406 cleanliness, e.g. 19/17/14');
            $table->string('source', 10)->default('manual')->comment('manual or upload');
            $table->string('status', 10)->default('draft')->comment('draft, review or approved');
            $table->string('application', 40)->nullable()->comment('the application the values were judged against');
            $table->string('severity', 10)->nullable()->comment('normal, monitor, caution or critical');
            $table->text('severity_reason')->nullable();
            $table->text('data_gaps')->nullable()->comment('JSON list');
            $table->text('interpretation')->nullable();
            $table->text('recommendations')->nullable();
            $table->string('report_no', 30)->nullable()->unique('os_report_no_uq');
            $table->string('report_path')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'os_approver_fk')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'os_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['oil_sample_point_id', 'sample_date'], 'os_point_date_idx');
            $table->index(['status', 'severity'], 'os_status_idx');
        });
    }

    private function createValues(): void
    {
        if (Schema::hasTable('oil_sample_values') || ! Schema::hasTable('oil_samples')) {
            return;
        }

        Schema::create('oil_sample_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oil_sample_id')->constrained('oil_samples', 'id', 'osv_sample_fk')->cascadeOnDelete();
            $table->string('parameter', 40);
            $table->string('category', 20);
            $table->decimal('value', 14, 4)->nullable()->comment('empty = not tested, never 0');
            $table->string('unit', 20)->nullable();
            $table->string('status', 12)->default('ok')->comment('ok, caution, critical, no_limit or not_tested');
            $table->decimal('caution_at', 14, 4)->nullable()->comment('the limits used, kept with the value');
            $table->decimal('critical_at', 14, 4)->nullable();
            $table->string('limit_source')->nullable();
            $table->unique(['oil_sample_id', 'parameter'], 'osv_sample_param_uq');
            $table->index('parameter', 'osv_param_idx');
        });
    }

    private function addPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return;
        }

        foreach (self::PERMISSIONS as $permission) {
            if (! DB::table('permissions')->where('slug', $permission['slug'])->exists()) {
                DB::table('permissions')->insert($permission + ['created_at' => now(), 'updated_at' => now()]);
            }
        }

        $ids = fn (array $slugs) => DB::table('permissions')->whereIn('slug', $slugs)->pluck('id');
        $all = array_column(self::PERMISSIONS, 'slug');

        // Management (whoever can edit clients) gets everything.
        $editId = DB::table('permissions')->where('slug', 'clients.edit')->value('id');
        if ($editId) {
            foreach (DB::table('permission_role')->where('permission_id', $editId)->pluck('role_id') as $roleId) {
                $this->grant($roleId, $ids($all));
            }
        }
        if ($adminRole = DB::table('roles')->where('slug', 'system-administrator')->value('id')) {
            $this->grant($adminRole, $ids($all));
        }
        // Salespeople view and add, on their own clients only.
        if ($salesRole = DB::table('roles')->where('slug', 'salesperson')->value('id')) {
            $this->grant($salesRole, $ids(['oil.view', 'oil.create']));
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

    /**
     * The oil platform's starting limits: application, parameter, category, unit,
     * direction, caution max, critical max, caution min, critical min,
     * band caution %, band critical %, source, notes.
     */
    private function defaultLimits(): array
    {
        return [
            ['diesel_engine', 'Fe', 'wear_metal', 'ppm', 'upper', 60, 100, null, null, null, null, 'Generic baseline', 'Liners, rings, camshaft'],
            ['diesel_engine', 'Cu', 'wear_metal', 'ppm', 'upper', 30, 60, null, null, null, null, 'Generic baseline', 'Bearings, bushings, cooler'],
            ['diesel_engine', 'Pb', 'wear_metal', 'ppm', 'upper', 25, 50, null, null, null, null, 'Generic baseline', 'Bearing overlay'],
            ['diesel_engine', 'Cr', 'wear_metal', 'ppm', 'upper', 15, 25, null, null, null, null, 'Generic baseline', 'Ring plating'],
            ['diesel_engine', 'Al', 'wear_metal', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', 'Pistons'],
            ['diesel_engine', 'Sn', 'wear_metal', 'ppm', 'upper', 12, 25, null, null, null, null, 'Generic baseline', 'Bearing overlay'],
            ['diesel_engine', 'Ni', 'wear_metal', 'ppm', 'upper', 8, 15, null, null, null, null, 'Generic baseline', 'Valve/turbo alloys'],
            ['diesel_engine', 'Si', 'contaminant', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', 'Dirt ingress - check air filtration'],
            ['diesel_engine', 'Na', 'contaminant', 'ppm', 'upper', 30, 60, null, null, null, null, 'Generic baseline', 'Coolant indicator'],
            ['diesel_engine', 'K', 'contaminant', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', 'Coolant indicator'],
            ['diesel_engine', 'water_pct', 'contaminant', '%', 'upper', 0.1, 0.25, null, null, null, null, 'ASTM D6304 practice', 'Free/emulsified water'],
            ['diesel_engine', 'fuel_dilution_pct', 'contaminant', '%', 'upper', 3, 5, null, null, null, null, 'Generic baseline', 'Injector/pump leakage'],
            ['diesel_engine', 'soot_pct', 'contaminant', '%', 'upper', 2, 3, null, null, null, null, 'Generic baseline', 'Combustion efficiency'],
            ['diesel_engine', 'visc100', 'fluid_property', 'cSt', 'band', null, null, null, null, 10, 20, 'ASTM D445', '±10% caution / ±20% critical vs new oil'],
            ['diesel_engine', 'tbn', 'fluid_property', 'mgKOH/g', 'lower', null, null, 4, 2.5, null, null, 'ASTM D2896', 'Reserve alkalinity'],
            ['diesel_engine', 'oxidation', 'fluid_property', 'Abs/cm', 'upper', 20, 30, null, null, null, null, 'ASTM E2412', 'FTIR oxidation'],
            ['diesel_engine', 'nitration', 'fluid_property', 'Abs/cm', 'upper', 20, 30, null, null, null, null, 'ASTM E2412', 'FTIR nitration'],
            ['hydraulic', 'Fe', 'wear_metal', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', 'Pump/valve wear'],
            ['hydraulic', 'Cu', 'wear_metal', 'ppm', 'upper', 15, 30, null, null, null, null, 'Generic baseline', 'Bushings, cooler'],
            ['hydraulic', 'Cr', 'wear_metal', 'ppm', 'upper', 8, 15, null, null, null, null, 'Generic baseline', 'Rod plating'],
            ['hydraulic', 'Al', 'wear_metal', 'ppm', 'upper', 10, 20, null, null, null, null, 'Generic baseline', 'Pump components'],
            ['hydraulic', 'Si', 'contaminant', 'ppm', 'upper', 15, 25, null, null, null, null, 'Generic baseline', 'Dirt - check breathers/seals'],
            ['hydraulic', 'water_ppm', 'contaminant', 'ppm', 'upper', 200, 500, null, null, null, null, 'ASTM D6304', 'Karl Fischer'],
            ['hydraulic', 'iso_code', 'contaminant', 'ISO', 'upper', null, null, null, null, null, null, 'ISO 4406:2021', 'Target typically 18/16/13 or cleaner'],
            ['hydraulic', 'visc40', 'fluid_property', 'cSt', 'band', null, null, null, null, 10, 20, 'ASTM D445', '±10% caution / ±20% critical vs new oil'],
            ['hydraulic', 'an', 'fluid_property', 'mgKOH/g', 'upper', 0.5, 1, null, null, null, null, 'ASTM D664', 'Acid number rise over new oil'],
            ['gearbox', 'Fe', 'wear_metal', 'ppm', 'upper', 100, 200, null, null, null, null, 'Generic baseline', 'Gear/bearing wear'],
            ['gearbox', 'Cu', 'wear_metal', 'ppm', 'upper', 40, 80, null, null, null, null, 'Generic baseline', 'Bearing cages, bushings'],
            ['gearbox', 'Cr', 'wear_metal', 'ppm', 'upper', 15, 30, null, null, null, null, 'Generic baseline', 'Bearing races'],
            ['gearbox', 'Si', 'contaminant', 'ppm', 'upper', 25, 50, null, null, null, null, 'Generic baseline', 'Dirt ingress'],
            ['gearbox', 'water_ppm', 'contaminant', 'ppm', 'upper', 500, 1000, null, null, null, null, 'ASTM D6304', 'Karl Fischer'],
            ['gearbox', 'visc40', 'fluid_property', 'cSt', 'band', null, null, null, null, 10, 20, 'ASTM D445', '±10% caution / ±20% critical vs new oil'],
            ['gearbox', 'an', 'fluid_property', 'mgKOH/g', 'upper', 1, 2, null, null, null, null, 'ASTM D664', 'Acid number'],
            ['compressor', 'Fe', 'wear_metal', 'ppm', 'upper', 25, 50, null, null, null, null, 'Generic baseline', null],
            ['compressor', 'Cu', 'wear_metal', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', 'Cooler tubes'],
            ['compressor', 'Si', 'contaminant', 'ppm', 'upper', 15, 30, null, null, null, null, 'Generic baseline', 'Intake filtration'],
            ['compressor', 'water_ppm', 'contaminant', 'ppm', 'upper', 300, 600, null, null, null, null, 'ASTM D6304', 'Condensate carryover'],
            ['compressor', 'visc40', 'fluid_property', 'cSt', 'band', null, null, null, null, 10, 20, 'ASTM D445', '±10% / ±20%'],
            ['compressor', 'an', 'fluid_property', 'mgKOH/g', 'upper', 0.5, 1, null, null, null, null, 'ASTM D664', 'Oxidation by-products'],
            ['turbine', 'Fe', 'wear_metal', 'ppm', 'upper', 10, 20, null, null, null, null, 'Generic baseline', null],
            ['turbine', 'Cu', 'wear_metal', 'ppm', 'upper', 10, 20, null, null, null, null, 'Generic baseline', null],
            ['turbine', 'Si', 'contaminant', 'ppm', 'upper', 10, 20, null, null, null, null, 'Generic baseline', null],
            ['turbine', 'water_ppm', 'contaminant', 'ppm', 'upper', 150, 300, null, null, null, null, 'ASTM D6304', null],
            ['turbine', 'iso_code', 'contaminant', 'ISO', 'upper', null, null, null, null, null, null, 'ISO 4406:2021', 'Target 16/14/11 typical'],
            ['turbine', 'visc40', 'fluid_property', 'cSt', 'band', null, null, null, null, 5, 10, 'ASTM D445', '±5% caution / ±10% critical'],
            ['turbine', 'an', 'fluid_property', 'mgKOH/g', 'upper', 0.3, 0.5, null, null, null, null, 'ASTM D664', null],
            ['turbine', 'rpvot_pct', 'fluid_property', '%', 'lower', null, null, 50, 25, null, null, 'ASTM D2272', '% of new oil RPVOT retained'],
            ['transformer', 'water_ppm', 'contaminant', 'ppm', 'upper', 25, 35, null, null, null, null, 'IEC 60422 guidance', 'Moisture in oil'],
            ['transformer', 'an', 'fluid_property', 'mgKOH/g', 'upper', 0.15, 0.3, null, null, null, null, 'ASTM D974', 'Acidity'],
            ['transformer', 'bdv_kv', 'fluid_property', 'kV', 'lower', null, null, 40, 30, null, null, 'ASTM D877/D1816', 'Breakdown voltage'],
            ['transformer', 'ift_mn_m', 'fluid_property', 'mN/m', 'lower', null, null, 25, 20, null, null, 'ASTM D971', 'Interfacial tension'],
            ['gas_engine', 'Fe', 'wear_metal', 'ppm', 'upper', 40, 75, null, null, null, null, 'Generic baseline', null],
            ['gas_engine', 'Cu', 'wear_metal', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', null],
            ['gas_engine', 'Pb', 'wear_metal', 'ppm', 'upper', 20, 40, null, null, null, null, 'Generic baseline', null],
            ['gas_engine', 'Si', 'contaminant', 'ppm', 'upper', 15, 30, null, null, null, null, 'Generic baseline', null],
            ['gas_engine', 'water_pct', 'contaminant', '%', 'upper', 0.1, 0.2, null, null, null, null, 'ASTM D6304', null],
            ['gas_engine', 'visc40', 'fluid_property', 'cSt', 'band', null, null, null, null, 10, 20, 'ASTM D445', '±10% / ±20%'],
            ['gas_engine', 'tbn', 'fluid_property', 'mgKOH/g', 'lower', null, null, 2.5, 1.5, null, null, 'ASTM D2896', null],
            ['gas_engine', 'an', 'fluid_property', 'mgKOH/g', 'upper', 1.5, 2.5, null, null, null, null, 'ASTM D664', null],
            ['gas_engine', 'nitration', 'fluid_property', 'Abs/cm', 'upper', 25, 40, null, null, null, null, 'ASTM E2412', null],
        ];
    }
};

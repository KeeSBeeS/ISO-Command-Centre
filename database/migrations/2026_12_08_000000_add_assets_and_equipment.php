<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * v3.4.0: assets (the client's machines) on plants, the equipment we fit or
 * service on them, service history, photos, and the lists management keeps
 * (asset types, equipment types and the extra fields per equipment type).
 *
 * Every step only adds what is missing. Default lists are seeded only when
 * their table is created.
 */
return new class extends Migration
{
    /** Permissions added in v3.4.0. Keep in step with InstallController::defaultPermissions(). */
    public const PERMISSIONS = [
        ['slug' => 'assets.view', 'name' => 'View Assets & Equipment', 'module' => 'Assets & Equipment', 'description' => 'See plants\' assets, installed equipment, service history and photos for the clients this person may see.'],
        ['slug' => 'assets.create', 'name' => 'Add Assets & Equipment', 'module' => 'Assets & Equipment', 'description' => 'Add assets, installed equipment and photos.'],
        ['slug' => 'assets.edit', 'name' => 'Edit Assets & Equipment', 'module' => 'Assets & Equipment', 'description' => 'Edit and replace assets and installed equipment.'],
        ['slug' => 'assets.delete', 'name' => 'Delete Assets & Equipment', 'module' => 'Assets & Equipment', 'description' => 'Delete assets, equipment, service records and photos. Deleted records can be restored.'],
        ['slug' => 'assets.service', 'name' => 'Record Equipment Services', 'module' => 'Assets & Equipment', 'description' => 'Add service records to installed equipment.'],
        ['slug' => 'asset_settings.manage', 'name' => 'Manage Asset Settings', 'module' => 'Assets & Equipment', 'description' => 'Add and remove asset types, equipment types and the extra fields per equipment type.'],
    ];

    public function up(): void
    {
        $this->createAssetTypes();
        $this->createAssets();
        $this->createEquipmentTypes();
        $this->createEquipmentFields();
        $this->createInstalledEquipment();
        $this->createServices();
        $this->createPhotos();
        $this->addPermissions();
    }

    public function down(): void
    {
        // Rollbacks restore a database backup instead (see CLAUDE.md).
    }

    private function createAssetTypes(): void
    {
        if (Schema::hasTable('asset_types')) {
            return;
        }

        Schema::create('asset_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $types = ['Mill', 'Crusher', 'Conveyor drive', 'Gearbox', 'Pump', 'Hydraulic power unit', 'Compressor', 'Fan', 'Thickener', 'Screen', 'Agitator', 'Other'];
        foreach ($types as $i => $name) {
            DB::table('asset_types')->insert([
                'name' => $name, 'slug' => Str::slug($name), 'sort_order' => ($i + 1) * 10,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createAssets(): void
    {
        if (Schema::hasTable('client_assets') || ! Schema::hasTable('client_plants')) {
            return;
        }

        Schema::create('client_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_plant_id')->constrained('client_plants', 'id', 'ca_plant_fk')->cascadeOnDelete();
            $table->foreignId('asset_type_id')->nullable()->constrained('asset_types', 'id', 'ca_type_fk')->nullOnDelete();
            $table->string('name')->comment('name or tag, e.g. Mill A');
            $table->string('area')->nullable()->comment('optional area / section, e.g. Milling');
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->string('criticality', 1)->nullable()->comment('A, B or C');
            $table->string('status', 20)->default('in_service');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'ca_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['client_plant_id', 'area'], 'ca_plant_area_idx');
        });
    }

    private function createEquipmentTypes(): void
    {
        if (Schema::hasTable('equipment_types')) {
            return;
        }

        Schema::create('equipment_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $types = ['Filter', 'Breather', 'Automatic lubricator', 'Oil conditioning unit', 'Level / sight glass', 'Sample port', 'Magnetic drain plug', 'Quick-connect', 'Other'];
        foreach ($types as $i => $name) {
            DB::table('equipment_types')->insert([
                'name' => $name, 'slug' => Str::slug($name), 'sort_order' => ($i + 1) * 10,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function createEquipmentFields(): void
    {
        if (Schema::hasTable('equipment_fields') || ! Schema::hasTable('equipment_types')) {
            return;
        }

        Schema::create('equipment_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_type_id')->constrained('equipment_types', 'id', 'ef_type_fk')->cascadeOnDelete();
            $table->string('label');
            $table->string('key', 60)->comment('stored as the key in installed_equipment.details');
            $table->string('field_type', 10)->default('text')->comment('text, number, date, select or boolean');
            $table->string('unit', 20)->nullable();
            $table->text('options')->nullable()->comment('JSON list for select fields');
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('sort_order')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['equipment_type_id', 'key'], 'ef_type_key_uq');
        });

        $fields = [
            'filter' => [
                ['Micron rating', 'micron_rating', 'number', 'µm', null],
                ['Beta ratio', 'beta_ratio', 'text', null, null],
                ['Element part number', 'element_part_number', 'text', null, null],
                ['Media', 'media', 'select', null, ['Cellulose', 'Glass fibre', 'Synthetic', 'Wire mesh']],
                ['Flow rate', 'flow_rate', 'number', 'L/min', null],
                ['Housing type', 'housing_type', 'text', null, null],
            ],
            'breather' => [
                ['Desiccant type', 'desiccant_type', 'text', null, null],
                ['Connection size', 'connection_size', 'text', null, null],
                ['Capacity', 'capacity', 'text', null, null],
                ['Check valve', 'check_valve', 'boolean', null, null],
            ],
            'automatic-lubricator' => [
                ['Lubricant / grease', 'lubricant', 'text', null, null],
                ['Cartridge size', 'cartridge_size', 'number', 'ml', null],
                ['Discharge setting', 'discharge_months', 'number', 'months', null],
                ['Number of points', 'points', 'number', null, null],
            ],
            'oil-conditioning-unit' => [
                ['Flow rate', 'flow_rate', 'number', 'L/min', null],
                ['Filter element part number', 'element_part_number', 'text', null, null],
                ['Micron rating', 'micron_rating', 'number', 'µm', null],
                ['Water removal', 'water_removal', 'boolean', null, null],
            ],
        ];

        foreach ($fields as $typeSlug => $rows) {
            $typeId = DB::table('equipment_types')->where('slug', $typeSlug)->value('id');
            if (! $typeId) {
                continue;
            }
            foreach ($rows as $i => [$label, $key, $type, $unit, $options]) {
                DB::table('equipment_fields')->insert([
                    'equipment_type_id' => $typeId, 'label' => $label, 'key' => $key, 'field_type' => $type,
                    'unit' => $unit, 'options' => $options ? json_encode($options) : null, 'is_required' => false,
                    'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function createInstalledEquipment(): void
    {
        if (Schema::hasTable('installed_equipment') || ! Schema::hasTable('client_assets')) {
            return;
        }

        Schema::create('installed_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_asset_id')->constrained('client_assets', 'id', 'ie_asset_fk')->cascadeOnDelete();
            $table->foreignId('equipment_type_id')->nullable()->constrained('equipment_types', 'id', 'ie_type_fk')->nullOnDelete();
            $table->string('position')->nullable()->comment('where on the asset, e.g. Gearbox drive end');
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable()->comment('model or part number');
            $table->text('serial_numbers')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->date('installed_on')->nullable();
            $table->string('installed_by')->nullable();
            $table->boolean('supplied_by_us')->default(true);
            $table->unsignedInteger('service_interval_days')->nullable();
            $table->date('last_service_on')->nullable();
            $table->date('next_service_due')->nullable()->index('ie_next_due_idx');
            $table->string('status', 20)->default('active')->comment('active, removed or replaced');
            $table->unsignedBigInteger('replaced_by_id')->nullable()->comment('the item that replaced this one');
            $table->text('details')->nullable()->comment('JSON: extra fields of the equipment type');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'ie_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function createServices(): void
    {
        if (Schema::hasTable('equipment_services') || ! Schema::hasTable('installed_equipment')) {
            return;
        }

        Schema::create('equipment_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installed_equipment_id')->constrained('installed_equipment', 'id', 'es_equipment_fk')->cascadeOnDelete();
            $table->date('serviced_on');
            $table->string('action', 30)->comment('inspection, element_replaced, top_up, repair, removed or other');
            $table->string('performed_by')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'es_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['installed_equipment_id', 'serviced_on'], 'es_equipment_date_idx');
        });
    }

    private function createPhotos(): void
    {
        if (Schema::hasTable('client_photos')) {
            return;
        }

        Schema::create('client_photos', function (Blueprint $table) {
            $table->id();
            $table->string('photoable_type', 20)->comment('asset, equipment or service');
            $table->unsignedBigInteger('photoable_id');
            $table->string('path')->comment('private storage, never a public link');
            $table->string('thumb_path');
            $table->string('original_name')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->string('caption')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'ph_creator_fk')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['photoable_type', 'photoable_id'], 'ph_owner_idx');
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

        $adminRole = DB::table('roles')->where('slug', 'system-administrator')->value('id');
        if ($adminRole) {
            $this->grant($adminRole, $ids($all));
        }

        // Salespeople view and add, on their own clients only.
        $salesRole = DB::table('roles')->where('slug', 'salesperson')->value('id');
        if ($salesRole) {
            $this->grant($salesRole, $ids(['assets.view', 'assets.create', 'assets.service']));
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

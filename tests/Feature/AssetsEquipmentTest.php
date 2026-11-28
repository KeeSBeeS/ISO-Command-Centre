<?php

namespace Tests\Feature;

use App\Models\AssetType;
use App\Models\ClientAsset;
use App\Models\ClientChange;
use App\Models\ClientPhoto;
use App\Models\ContactRole;
use App\Models\Customer;
use App\Models\EquipmentField;
use App\Models\EquipmentService;
use App\Models\EquipmentType;
use App\Models\InstalledEquipment;
use App\Models\User;
use App\Services\PhotoStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/**
 * v3.4.0: assets on plants, installed equipment with per-type extra fields,
 * service history, photos and the asset settings lists.
 */
class AssetsEquipmentTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->useStoragePath(sys_get_temp_dir().'/iso-test-'.bin2hex(random_bytes(4)));
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            mkdir(storage_path($dir), 0755, true);
        }
        $this->installIsoSchema();
        Storage::fake('local');
        $this->admin = $this->userWithRole('system-administrator');
        $this->manager = $this->userWithRole('manager');
        $this->sales = $this->userWithRole('salesperson');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg(storage_path()));
        parent::tearDown();
    }

    /** A client of $owner with a site and a plant. */
    private function plantOf(User $owner, string $name = 'DRD Gold'): array
    {
        $this->actingAs($owner);
        $client = Customer::create(['company_name' => $name, 'location' => 'Brakpan', 'industry' => 'Gold', 'status' => 'active', 'created_by' => $owner->id]);
        $site = $client->sites()->create(['name' => 'Ergo', 'town' => 'Brakpan', 'province' => 'Gauteng', 'created_by' => $owner->id]);
        $plant = $site->plants()->create(['name' => 'Plant 2', 'created_by' => $owner->id]);

        return [$client, $site, $plant];
    }

    private function filterType(): EquipmentType
    {
        return EquipmentType::where('slug', 'filter')->firstOrFail();
    }

    private function equipmentOn(ClientAsset $asset, array $extra = []): InstalledEquipment
    {
        return $asset->equipment()->create($extra + [
            'equipment_type_id' => $this->filterType()->id, 'position' => 'Gearbox', 'quantity' => 1, 'status' => 'active',
            'details' => ['micron_rating' => 10], 'created_by' => $this->admin->id,
        ]);
    }

    public function test_a_salesperson_adds_assets_equipment_services_and_photos_on_their_own_client(): void
    {
        [$client, , $plant] = $this->plantOf($this->sales);
        $this->actingAs($this->sales);

        $this->post("/clients/{$client->id}/plants/{$plant->id}/assets", [
            'name' => 'Mill A', 'asset_type_id' => AssetType::where('slug', 'mill')->value('id'), 'area' => 'Milling', 'status' => 'in_service',
        ])->assertRedirect();
        $asset = ClientAsset::where('name', 'Mill A')->firstOrFail();

        // The type is picked first; its extra fields come with it.
        $this->get("/clients/{$client->id}/assets/{$asset->id}/equipment/create")->assertOk()->assertSee('Breather');
        $this->get("/clients/{$client->id}/assets/{$asset->id}/equipment/create?type={$this->filterType()->id}")->assertOk()->assertSee('Micron rating');

        $this->post("/clients/{$client->id}/assets/{$asset->id}/equipment", [
            'equipment_type_id' => $this->filterType()->id, 'position' => 'Gearbox drive end', 'quantity' => 2,
            'service_interval_days' => 90, 'details' => ['micron_rating' => '10', 'media' => 'Glass fibre'],
        ])->assertSessionHasNoErrors();
        $equipment = InstalledEquipment::where('position', 'Gearbox drive end')->firstOrFail();
        $this->assertSame(10, $equipment->details['micron_rating']);
        $this->assertSame('Glass fibre', $equipment->details['media']);

        $this->post("/clients/{$client->id}/equipment/{$equipment->id}/services", [
            'serviced_on' => today()->subDays(5)->format('Y-m-d'), 'action' => 'element_replaced',
            'photos' => [UploadedFile::fake()->image('before.jpg', 3000, 2000)],
        ])->assertSessionHasNoErrors();
        $equipment->refresh();
        $this->assertTrue($equipment->last_service_on->isSameDay(today()->subDays(5)));
        $this->assertTrue($equipment->next_service_due->isSameDay(today()->addDays(85)));

        $this->post("/clients/{$client->id}/photos", [
            'owner_type' => 'asset', 'owner_id' => $asset->id, 'caption' => 'Nameplate',
            'photos' => [UploadedFile::fake()->image('plate.png', 800, 600)],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, ClientPhoto::count());

        $this->get("/clients/{$client->id}/plants/{$plant->id}")->assertOk()->assertSee('Milling')->assertSee('Mill A');
        $this->get("/clients/{$client->id}/assets/{$asset->id}")->assertOk()->assertSee('Gearbox drive end')->assertSee('Nameplate')
            ->assertDontSee('Delete asset');
        $this->get("/clients/{$client->id}/equipment/{$equipment->id}")->assertOk()->assertSee('10 µm')->assertSee('Element / cartridge replaced');
    }

    public function test_a_salesperson_cannot_edit_delete_or_replace(): void
    {
        [$client, , $plant] = $this->plantOf($this->sales);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service', 'created_by' => $this->sales->id]);
        $equipment = $this->equipmentOn($asset);
        $service = $equipment->services()->create(['serviced_on' => today(), 'action' => 'inspection']);
        $this->actingAs($this->sales);

        $this->get("/clients/{$client->id}/assets/{$asset->id}/edit")->assertForbidden();
        $this->put("/clients/{$client->id}/assets/{$asset->id}", ['name' => 'X', 'status' => 'standby'])->assertForbidden();
        $this->delete("/clients/{$client->id}/assets/{$asset->id}")->assertForbidden();
        $this->put("/clients/{$client->id}/equipment/{$equipment->id}", ['quantity' => 9, 'status' => 'active'])->assertForbidden();
        $this->post("/clients/{$client->id}/equipment/{$equipment->id}/replace", ['replaced_on' => today()->format('Y-m-d')])->assertForbidden();
        $this->delete("/clients/{$client->id}/equipment/{$equipment->id}")->assertForbidden();
        $this->delete("/clients/{$client->id}/services/{$service->id}")->assertForbidden();
        $this->get('/settings/assets')->assertForbidden();

        $this->assertSame('Mill A', $asset->fresh()->name);
        $this->assertNotNull($equipment->fresh());
    }

    public function test_assets_of_other_salespeoples_clients_cannot_be_seen_or_touched(): void
    {
        [$theirClient, , $theirPlant] = $this->plantOf($this->userWithRole('salesperson'), 'Harmony');
        $theirAsset = $theirPlant->assets()->create(['name' => 'Their mill', 'status' => 'in_service']);
        $theirEquipment = $this->equipmentOn($theirAsset);
        $photo = app(PhotoStorage::class)->store(UploadedFile::fake()->image('x.jpg'), 'asset', $theirAsset->id, null);
        [$myClient] = $this->plantOf($this->sales, 'Exxaro');
        $this->actingAs($this->sales);

        $this->get("/clients/{$theirClient->id}/plants/{$theirPlant->id}")->assertNotFound();
        $this->get("/clients/{$theirClient->id}/assets/{$theirAsset->id}")->assertNotFound();
        $this->get("/clients/{$theirClient->id}/photos/{$photo->id}/full")->assertNotFound();
        // Swapping in your own client in the address doesn't help either.
        $this->get("/clients/{$myClient->id}/assets/{$theirAsset->id}")->assertNotFound();
        $this->get("/clients/{$myClient->id}/equipment/{$theirEquipment->id}")->assertNotFound();
        $this->get("/clients/{$myClient->id}/photos/{$photo->id}/thumb")->assertNotFound();
        $this->post("/clients/{$myClient->id}/photos", ['owner_type' => 'asset', 'owner_id' => $theirAsset->id, 'photos' => [UploadedFile::fake()->image('y.jpg')]])->assertNotFound();
        $this->post("/clients/{$myClient->id}/equipment/{$theirEquipment->id}/services", ['serviced_on' => today()->format('Y-m-d'), 'action' => 'inspection'])->assertNotFound();
    }

    public function test_photos_are_resized_private_and_only_served_after_a_check(): void
    {
        [$client, , $plant] = $this->plantOf($this->admin);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        $this->actingAs($this->admin)->post("/clients/{$client->id}/photos", [
            'owner_type' => 'asset', 'owner_id' => $asset->id, 'photos' => [UploadedFile::fake()->image('big.jpg', 4000, 3000)],
        ])->assertSessionHasNoErrors();

        $photo = ClientPhoto::firstOrFail();
        $this->assertSame(1600, $photo->width);
        $this->assertSame(1200, $photo->height);
        Storage::disk('local')->assertExists([$photo->path, $photo->thumb_path]);
        [$thumbWidth] = getimagesizefromstring(Storage::disk('local')->get($photo->thumb_path));
        $this->assertSame(400, $thumbWidth);

        $this->get("/clients/{$client->id}/photos/{$photo->id}/full")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/clients/{$client->id}/photos/{$photo->id}/thumb")->assertOk();

        // Not a public file, and not for people without asset access.
        $this->assertStringNotContainsString('public', Storage::disk('local')->path($photo->path));
        $employee = $this->userWithRole('employee');
        $this->actingAs($employee)->get("/clients/{$client->id}/photos/{$photo->id}/full")->assertForbidden();

        // Only images are accepted.
        $this->actingAs($this->admin)->post("/clients/{$client->id}/photos", [
            'owner_type' => 'asset', 'owner_id' => $asset->id, 'photos' => [UploadedFile::fake()->create('evil.php', 10, 'text/plain')],
        ])->assertSessionHasErrors('photos.0');
    }

    public function test_extra_fields_are_validated_by_type(): void
    {
        [$client, , $plant] = $this->plantOf($this->admin);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        EquipmentField::where('key', 'micron_rating')->where('equipment_type_id', $this->filterType()->id)->update(['is_required' => true]);
        $url = "/clients/{$client->id}/assets/{$asset->id}/equipment";

        $this->actingAs($this->admin)->post($url, ['equipment_type_id' => $this->filterType()->id, 'quantity' => 1, 'details' => ['media' => 'Paper']])
            ->assertSessionHasErrors(['details.micron_rating', 'details.media']);
        $this->post($url, ['equipment_type_id' => $this->filterType()->id, 'quantity' => 1, 'details' => ['micron_rating' => 'ten']])
            ->assertSessionHasErrors('details.micron_rating');
        $this->post($url, ['equipment_type_id' => $this->filterType()->id, 'quantity' => 1, 'details' => ['micron_rating' => '25']])
            ->assertSessionHasNoErrors();
    }

    public function test_replacing_keeps_the_old_item_and_its_history(): void
    {
        [$client, , $plant] = $this->plantOf($this->admin);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        $old = $this->equipmentOn($asset, ['service_interval_days' => 30, 'serial_numbers' => 'OLD-1']);
        $old->services()->create(['serviced_on' => today()->subDays(40), 'action' => 'inspection']);
        $old->refreshLastService();
        $this->assertSame('overdue', $old->fresh()->dueState());

        $this->actingAs($this->manager)->post("/clients/{$client->id}/equipment/{$old->id}/replace", [
            'replaced_on' => today()->format('Y-m-d'), 'serial_numbers' => 'NEW-1',
        ])->assertRedirect();

        $old->refresh();
        $new = InstalledEquipment::where('serial_numbers', 'NEW-1')->firstOrFail();
        $this->assertSame('replaced', $old->status);
        $this->assertSame($new->id, $old->replaced_by_id);
        $this->assertNull($old->next_service_due);
        $this->assertSame(2, $old->services()->count());
        $this->assertSame('active', $new->status);
        $this->assertSame(['micron_rating' => 10], $new->details);
        $this->assertTrue($new->next_service_due->isSameDay(today()->addDays(30)));
        $this->get("/clients/{$client->id}/equipment/{$old->id}")->assertOk()->assertSee('Replaced on');
    }

    public function test_removed_service_stops_reminders_and_deleted_services_reset_last_service(): void
    {
        [$client, , $plant] = $this->plantOf($this->admin);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        $equipment = $this->equipmentOn($asset, ['service_interval_days' => 60]);
        $this->actingAs($this->manager);

        $this->post("/clients/{$client->id}/equipment/{$equipment->id}/services", ['serviced_on' => today()->subDays(20)->format('Y-m-d'), 'action' => 'inspection']);
        $this->post("/clients/{$client->id}/equipment/{$equipment->id}/services", ['serviced_on' => today()->format('Y-m-d'), 'action' => 'top_up']);
        $this->assertTrue($equipment->fresh()->last_service_on->isToday());

        $latest = EquipmentService::where('action', 'top_up')->firstOrFail();
        $this->delete("/clients/{$client->id}/services/{$latest->id}")->assertRedirect();
        $this->assertTrue($equipment->fresh()->last_service_on->isSameDay(today()->subDays(20)));

        $this->post("/clients/{$client->id}/equipment/{$equipment->id}/services", ['serviced_on' => today()->format('Y-m-d'), 'action' => 'removed']);
        $this->assertSame('removed', $equipment->fresh()->status);
        $this->assertNull($equipment->fresh()->next_service_due);
    }

    public function test_deleting_and_restoring_assets_is_logged(): void
    {
        [$client, , $plant] = $this->plantOf($this->admin);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        $this->actingAs($this->manager)->delete("/clients/{$client->id}/assets/{$asset->id}")->assertRedirect();
        $this->assertSoftDeleted('client_assets', ['id' => $asset->id]);
        $this->get("/clients/{$client->id}/plants/{$plant->id}")->assertSee('Mill A deleted')->assertDontSee("/assets/{$asset->id}", false);

        $this->actingAs($this->admin)->get("/clients/{$client->id}")->assertSee('Deleted from this client')->assertSee('Mill A');
        $this->post("/clients/restore/asset/{$asset->id}")->assertRedirect();
        $this->assertNotSoftDeleted('client_assets', ['id' => $asset->id]);

        $actions = ClientChange::where('subject_type', 'asset')->where('customer_id', $client->id)->pluck('action')->all();
        $this->assertSame(['added', 'deleted', 'restored'], $actions);
    }

    public function test_management_adds_and_removes_types_and_fields(): void
    {
        $this->actingAs($this->manager);
        $this->get('/settings/assets')->assertOk()->assertSee('Asset types')->assertSee('Equipment types');

        $this->post('/settings/assets/asset-types', ['name' => 'Ball mill'])->assertRedirect();
        $unused = AssetType::where('name', 'Ball mill')->firstOrFail();
        $this->delete("/settings/assets/asset-types/{$unused->id}")->assertRedirect();
        $this->assertModelMissing($unused);

        // A type in use is hidden, not deleted.
        [, , $plant] = $this->plantOf($this->admin);
        $mill = AssetType::where('slug', 'mill')->firstOrFail();
        $plant->assets()->create(['name' => 'Mill A', 'asset_type_id' => $mill->id, 'status' => 'in_service']);
        $this->actingAs($this->manager)->delete("/settings/assets/asset-types/{$mill->id}");
        $this->assertFalse($mill->fresh()->is_active);

        $this->post('/settings/assets/equipment-types', ['name' => 'Grease gun'])->assertRedirect();
        $type = EquipmentType::where('name', 'Grease gun')->firstOrFail();
        $this->post("/settings/assets/equipment-types/{$type->id}/fields", [
            'label' => 'Nozzle', 'field_type' => 'select', 'options' => "Flat\nPointed", 'is_required' => '1',
        ])->assertSessionHasNoErrors();
        $field = $type->fields()->firstOrFail();
        $this->assertSame('nozzle', $field->key);
        $this->assertSame(['Flat', 'Pointed'], $field->options);

        // A field with values is hidden, and the values stay.
        $asset = ClientAsset::firstOrFail();
        $item = $asset->equipment()->create(['equipment_type_id' => $type->id, 'quantity' => 1, 'status' => 'active', 'details' => ['nozzle' => 'Flat']]);
        $this->delete("/settings/assets/equipment-types/{$type->id}/fields/{$field->id}");
        $this->assertFalse($field->fresh()->is_active);
        $this->assertSame('Flat', $item->fresh()->details['nozzle']);
    }

    public function test_contact_roles_from_phase_2_are_unaffected(): void
    {
        $this->assertSame(12, ContactRole::count());
    }
}

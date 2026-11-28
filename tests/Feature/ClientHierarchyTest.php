<?php

namespace Tests\Feature;

use App\Models\ClientChange;
use App\Models\ClientContact;
use App\Models\ClientPlant;
use App\Models\ClientSite;
use App\Models\ContactRole;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/**
 * v3.3.0: Client > Site > Plant with contacts. Salespeople add but never
 * edit or delete, and only see their own clients. Everything is logged.
 */
class ClientHierarchyTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;

    private User $admin;

    private User $manager;

    private User $sales;

    protected function setUp(): void
    {
        parent::setUp();
        // A throwaway storage folder, so the "installed" lock file never
        // lands in the real storage/ and other tests see a fresh site.
        $this->app->useStoragePath(sys_get_temp_dir().'/iso-test-'.bin2hex(random_bytes(4)));
        foreach (['app', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            mkdir(storage_path($dir), 0755, true);
        }
        $this->installIsoSchema();
        $this->admin = $this->userWithRole('system-administrator');
        $this->manager = $this->userWithRole('manager');
        $this->sales = $this->userWithRole('salesperson');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg(storage_path()));
        parent::tearDown();
    }

    private function role(string $slug): ContactRole
    {
        return ContactRole::where('slug', $slug)->firstOrFail();
    }

    /** A client with a site, a plant and a contact, added by $owner. */
    private function clientOf(User $owner, string $name = 'DRD Gold'): array
    {
        $this->actingAs($owner);
        $client = Customer::create(['company_name' => $name, 'location' => 'Westonaria, Gauteng', 'industry' => 'Gold mining', 'status' => 'active', 'created_by' => $owner->id]);
        $site = $client->sites()->create(['name' => 'Ergo', 'town' => 'Brakpan', 'province' => 'Gauteng', 'created_by' => $owner->id]);
        $plant = $site->plants()->create(['name' => 'Plant 2', 'created_by' => $owner->id]);
        $contact = $site->contacts()->create([
            'client_plant_id' => $plant->id, 'contact_role_id' => $this->role('foreman')->id,
            'first_name' => 'Sipho', 'phone' => '082 111 2222', 'status' => 'active', 'created_by' => $owner->id,
        ]);

        return [$client, $site, $plant, $contact];
    }

    public function test_a_salesperson_can_add_a_client_with_sites_plants_and_contacts(): void
    {
        $this->actingAs($this->sales)->post('/clients', [
            'company_name' => 'Sibanye-Stillwater', 'location' => 'Rustenburg, North West', 'industry' => 'Platinum mining',
        ])->assertRedirect();
        $client = Customer::where('company_name', 'Sibanye-Stillwater')->firstOrFail();
        $this->assertSame($this->sales->id, $client->created_by);

        $this->post("/clients/{$client->id}/sites", ['name' => 'Marikana', 'town' => 'Marikana', 'province' => 'North West'])->assertRedirect();
        $site = ClientSite::where('name', 'Marikana')->firstOrFail();

        $this->post("/clients/{$client->id}/sites/{$site->id}/plants", ['name' => 'K3 Concentrator'])->assertRedirect();
        $plant = ClientPlant::where('name', 'K3 Concentrator')->firstOrFail();

        $this->post("/clients/{$client->id}/sites/{$site->id}/contacts", [
            'contact_role_id' => $this->role('buyer')->id, 'first_name' => 'Anna', 'surname' => 'Botha',
            'email' => 'anna@example.com', 'phone' => '011 000 0000',
        ])->assertSessionHasNoErrors();
        $this->post("/clients/{$client->id}/sites/{$site->id}/contacts", [
            'plant' => $plant->id, 'contact_role_id' => $this->role('foreman')->id, 'first_name' => 'Jan', 'phone' => '082 000 0000',
        ])->assertSessionHasNoErrors();

        $this->assertNull(ClientContact::where('first_name', 'Anna')->value('client_plant_id'));
        $this->assertSame($plant->id, ClientContact::where('first_name', 'Jan')->value('client_plant_id'));

        // The summary page shows the site, its site-wide contact, the plant and its contact.
        $this->get("/clients/{$client->id}")->assertOk()
            ->assertSeeInOrder(['Marikana', 'Site-wide contacts', 'Anna Botha', 'Buyer / Procurement', 'K3 Concentrator', 'Jan', 'Foreman']);

        $this->assertSame(5, ClientChange::where('customer_id', $client->id)->where('action', 'added')->count());
    }

    public function test_a_salesperson_cannot_edit_delete_or_restore_anything(): void
    {
        [$client, $site, $plant, $contact] = $this->clientOf($this->sales);
        $this->actingAs($this->sales);

        $this->get("/clients/{$client->id}/edit")->assertForbidden();
        $this->put("/clients/{$client->id}", ['company_name' => 'X', 'location' => 'X', 'industry' => 'X', 'status' => 'active'])->assertForbidden();
        $this->delete("/clients/{$client->id}")->assertForbidden();
        $this->get("/clients/{$client->id}/history")->assertForbidden();
        $this->get("/clients/{$client->id}/sites/{$site->id}/edit")->assertForbidden();
        $this->put("/clients/{$client->id}/sites/{$site->id}", ['name' => 'X', 'town' => 'X', 'province' => 'Gauteng'])->assertForbidden();
        $this->delete("/clients/{$client->id}/sites/{$site->id}")->assertForbidden();
        $this->put("/clients/{$client->id}/plants/{$plant->id}", ['name' => 'X'])->assertForbidden();
        $this->delete("/clients/{$client->id}/plants/{$plant->id}")->assertForbidden();
        $this->put("/clients/{$client->id}/contacts/{$contact->id}", ['first_name' => 'X'])->assertForbidden();
        $this->delete("/clients/{$client->id}/contacts/{$contact->id}")->assertForbidden();
        $this->post("/clients/restore/client/{$client->id}")->assertForbidden();
        $this->get('/settings/contact-roles')->assertForbidden();

        $this->assertSame('DRD Gold', $client->fresh()->company_name);
        $this->assertNotNull($contact->fresh());

        $page = $this->get("/clients/{$client->id}")->assertOk();
        $page->assertSee('Add site')->assertDontSee('Delete client')->assertDontSee('History');
        $this->assertStringNotContainsString('/edit', (string) $page->getContent());
    }

    public function test_a_salesperson_only_sees_their_own_clients(): void
    {
        $otherSales = $this->userWithRole('salesperson');
        [$theirs, $theirSite] = $this->clientOf($otherSales, 'Harmony Gold');
        [$mine] = $this->clientOf($this->sales, 'Exxaro');

        $this->actingAs($this->sales)->get('/clients')->assertOk()->assertSee('Exxaro')->assertDontSee('Harmony Gold');
        $this->get("/clients/{$theirs->id}")->assertNotFound();
        $this->post("/clients/{$theirs->id}/sites", ['name' => 'X', 'town' => 'X', 'province' => 'Gauteng'])->assertNotFound();
        $this->post("/clients/{$theirs->id}/sites/{$theirSite->id}/plants", ['name' => 'X'])->assertNotFound();

        // A similar name added by someone else is counted, never named.
        $this->getJson('/clients/similar?name=Harmony')->assertOk()->assertJson(['own' => [], 'others' => 1])
            ->assertDontSee('Harmony Gold');
        $this->getJson('/clients/similar?name=Exxaro')->assertOk()->assertJsonPath('own.0.name', 'Exxaro');

        // Managers see every client.
        $this->actingAs($this->manager)->get('/clients')->assertSee('Exxaro')->assertSee('Harmony Gold');
        $this->get("/clients/{$theirs->id}")->assertOk();
    }

    public function test_nested_records_must_belong_to_the_client_in_the_address(): void
    {
        [$clientA] = $this->clientOf($this->admin, 'Client A');
        [, $siteB, $plantB, $contactB] = $this->clientOf($this->admin, 'Client B');
        $this->actingAs($this->admin);

        $this->get("/clients/{$clientA->id}/sites/{$siteB->id}/edit")->assertNotFound();
        $this->get("/clients/{$clientA->id}/plants/{$plantB->id}/edit")->assertNotFound();
        $this->get("/clients/{$clientA->id}/contacts/{$contactB->id}/edit")->assertNotFound();
        $this->post("/clients/{$clientA->id}/sites/{$siteB->id}/contacts", ['contact_role_id' => $this->role('other')->id, 'first_name' => 'X', 'job_title' => 'X', 'phone' => '1'])->assertNotFound();
    }

    public function test_the_role_decides_which_contact_fields_are_required(): void
    {
        [$client, $site, $plant] = $this->clientOf($this->sales);
        $this->actingAs($this->sales);
        $url = "/clients/{$client->id}/sites/{$site->id}/contacts";

        // Buyer: surname, email and phone.
        $this->post($url, ['contact_role_id' => $this->role('buyer')->id, 'first_name' => 'Anna'])
            ->assertSessionHasErrors(['surname', 'email', 'phone']);
        // A role is required first.
        $this->post($url, ['first_name' => 'Anna', 'phone' => '1'])->assertSessionHasErrors('contact_role_id');
        // Every contact needs a way to reach them.
        $this->post($url, ['contact_role_id' => $this->role('other')->id, 'first_name' => 'Kim', 'job_title' => 'Clerk'])
            ->assertSessionHasErrors('phone');
        $this->post($url, ['contact_role_id' => $this->role('other')->id, 'first_name' => 'Kim', 'job_title' => 'Clerk', 'email' => 'kim@example.com'])
            ->assertSessionHasNoErrors();
        // Site-only roles can't be used for a plant contact, and plant-only roles not site-wide.
        $this->post($url, ['plant' => $plant->id, 'contact_role_id' => $this->role('buyer')->id, 'first_name' => 'A', 'surname' => 'B', 'email' => 'a@example.com', 'phone' => '1'])
            ->assertSessionHasErrors('contact_role_id');
        $this->post($url, ['contact_role_id' => $this->role('foreman')->id, 'first_name' => 'A', 'phone' => '1'])
            ->assertSessionHasErrors('contact_role_id');
    }

    public function test_managers_edit_and_delete_and_only_restorers_restore(): void
    {
        [$client, $site, , $contact] = $this->clientOf($this->sales);
        $this->actingAs($this->manager);

        $this->put("/clients/{$client->id}/contacts/{$contact->id}", [
            'contact_role_id' => $contact->contact_role_id, 'first_name' => 'Sipho', 'phone' => '082 999 9999', 'status' => 'left',
        ])->assertSessionHasNoErrors();
        $this->assertSame('left', $contact->fresh()->status);

        $edit = ClientChange::where('subject_type', 'contact')->where('action', 'edited')->latest('id')->first();
        $this->assertSame($this->manager->name, $edit->user_name);
        $this->assertSame(['082 111 2222', '082 999 9999'], $edit->changes['phone']);

        $this->delete("/clients/{$client->id}/sites/{$site->id}")->assertRedirect();
        $this->assertSoftDeleted('client_sites', ['id' => $site->id]);
        $this->get("/clients/{$client->id}")->assertOk()->assertDontSee('Ergo');
        $this->post("/clients/restore/site/{$site->id}")->assertForbidden();

        $this->actingAs($this->admin)->get("/clients/{$client->id}")->assertSee('Deleted from this client');
        $this->post("/clients/restore/site/{$site->id}")->assertRedirect();
        $this->assertNotSoftDeleted('client_sites', ['id' => $site->id]);
        $this->get("/clients/{$client->id}/history")->assertOk()->assertSee('Restored')->assertSee('Deleted');

        $this->actingAs($this->manager)->delete("/clients/{$client->id}")->assertRedirect('/clients');
        $this->assertSoftDeleted('customers', ['id' => $client->id]);
        $this->actingAs($this->admin)->get('/clients?status=deleted')->assertSee('DRD Gold');
        $this->post("/clients/restore/client/{$client->id}")->assertRedirect();
        $this->assertNotSoftDeleted('customers', ['id' => $client->id]);
    }

    public function test_old_customer_links_and_details_still_work(): void
    {
        $this->actingAs($this->admin);
        $old = Customer::create(['company_name' => 'Old Co', 'contact_person' => 'Mr Smith', 'phone' => '012 345 6789', 'status' => 'active', 'created_by' => $this->admin->id]);

        $this->get('/customers')->assertRedirect('/clients');
        $this->get("/customers/{$old->id}")->assertRedirect("/clients/{$old->id}");
        $this->get("/clients/{$old->id}")->assertOk()->assertSee('Earlier details')->assertSee('Mr Smith')->assertSee('No sites yet');
    }

    public function test_contact_roles_can_be_managed_in_settings(): void
    {
        $this->actingAs($this->manager)->get('/settings/contact-roles')->assertForbidden();

        $this->actingAs($this->admin)->post('/settings/contact-roles', [
            'name' => 'Instrument Technician', 'applies_to' => 'plant', 'required_fields' => ['surname', 'mobile'],
            'needs_contact_method' => '1', 'is_active' => '1', 'sort_order' => 200,
        ])->assertRedirect('/settings/contact-roles');

        $role = ContactRole::where('name', 'Instrument Technician')->firstOrFail();
        $this->assertSame(['surname', 'mobile'], $role->required_fields);
        $this->assertSame('instrument-technician', $role->slug);
        $this->get('/settings/contact-roles')->assertOk()->assertSee('Instrument Technician');
    }
}

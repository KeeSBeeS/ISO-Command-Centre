<?php

namespace Tests\Feature;

use App\Models\ClientAsset;
use App\Models\ClientChange;
use App\Models\Customer;
use App\Models\OilLimit;
use App\Models\OilSample;
use App\Models\OilSamplePoint;
use App\Models\User;
use App\Oil\TrendService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/**
 * v3.5.0 oil analysis: sample points, readings entered by hand, rating against
 * limits, review and approval into a PDF report, trends, and access rules.
 */
class OilAnalysisTest extends TestCase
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

    /** A client of $owner down to an asset with a gearbox sample point (ISO VG 320). */
    private function pointOf(User $owner, string $name = 'DRD Gold'): array
    {
        $this->actingAs($owner);
        $client = Customer::create(['company_name' => $name, 'location' => 'Brakpan', 'industry' => 'Gold', 'status' => 'active', 'created_by' => $owner->id]);
        $site = $client->sites()->create(['name' => 'Ergo', 'town' => 'Brakpan', 'province' => 'Gauteng']);
        $plant = $site->plants()->create(['name' => 'Plant 2']);
        $asset = $plant->assets()->create(['name' => 'Mill A', 'status' => 'in_service']);
        $point = $asset->samplePoints()->create(['name' => 'Main gearbox', 'application' => 'gearbox', 'iso_vg' => 320, 'is_active' => true]);

        return [$client, $plant, $asset, $point];
    }

    private function reading(Customer $client, OilSamplePoint $point, array $values, string $date, string $then = 'review'): OilSample
    {
        $this->post("/clients/{$client->id}/sample-points/{$point->id}/readings", [
            'sample_date' => $date, 'lab_name' => 'WearCheck', 'machine_hours' => 12000, 'values' => $values, 'then' => $then,
        ])->assertSessionHasNoErrors();

        return OilSample::latest('id')->firstOrFail();
    }

    public function test_a_salesperson_adds_a_reading_that_is_rated_against_the_limits(): void
    {
        [$client, $plant, $asset] = $this->pointOf($this->sales);
        $this->actingAs($this->sales);

        // Add oil analysis: pick the asset, add its sample point, enter the reading.
        $this->get("/clients/{$client->id}/plants/{$plant->id}/oil/new")->assertOk()->assertSee('Mill A');
        $this->get("/clients/{$client->id}/plants/{$plant->id}/oil/new?asset={$asset->id}")->assertOk()->assertSee('Main gearbox');
        $this->post("/clients/{$client->id}/assets/{$asset->id}/sample-points", [
            'name' => 'Pinion bearing', 'application' => 'gearbox', 'iso_vg' => 220, 'next' => 'reading',
        ])->assertRedirect();
        $point = OilSamplePoint::where('name', 'Pinion bearing')->firstOrFail();

        $sample = $this->reading($client, $point, ['Fe' => '150', 'Si' => '12', 'Cu' => '', 'visc40' => '180', 'water_ppm' => '1200'], today()->format('Y-m-d'));

        $this->assertSame('review', $sample->status);
        $this->assertSame('critical', $sample->severity);
        $statuses = $sample->values()->pluck('status', 'parameter')->all();
        $this->assertSame(['Fe' => 'caution', 'Si' => 'ok', 'visc40' => 'caution', 'water_ppm' => 'critical'], $statuses);
        $this->assertArrayNotHasKey('Cu', $statuses, 'An empty value is not stored, so it can never read as 0.');

        $this->get("/clients/{$client->id}/readings/{$sample->id}")->assertOk()
            ->assertSee('Critical')->assertSee('Water')->assertSee('Gear teeth, shafts, bearing races')
            ->assertDontSee('Approve and make report');
    }

    public function test_salespeople_cannot_approve_reopen_or_change_readings_once_sent(): void
    {
        [$client, , , $point] = $this->pointOf($this->sales);
        $this->actingAs($this->sales);
        $sample = $this->reading($client, $point, ['Fe' => '50'], today()->format('Y-m-d'));

        $this->post("/clients/{$client->id}/readings/{$sample->id}/approve", ['interpretation' => 'Fine'])->assertForbidden();
        $this->get("/clients/{$client->id}/readings/{$sample->id}/edit")->assertForbidden();
        $this->put("/clients/{$client->id}/readings/{$sample->id}", ['sample_date' => today()->format('Y-m-d'), 'values' => ['Fe' => '1']])->assertForbidden();
        $this->delete("/clients/{$client->id}/readings/{$sample->id}")->assertForbidden();
        $this->get('/settings/oil')->assertForbidden();
        $this->get("/clients/{$client->id}/sample-points/{$point->id}/edit")->assertForbidden();
        $this->assertSame(50.0, $sample->values()->value('value'));

        // Their own draft they can still fix before sending it.
        $draft = $this->reading($client, $point, ['Fe' => '5'], today()->subDay()->format('Y-m-d'), 'draft');
        $this->put("/clients/{$client->id}/readings/{$draft->id}", ['sample_date' => today()->subDay()->format('Y-m-d'), 'values' => ['Fe' => '6']])->assertRedirect();
        $this->assertSame(6.0, $draft->values()->value('value'));
    }

    public function test_readings_of_other_salespeoples_clients_are_not_found(): void
    {
        [$theirClient, $theirPlant, , $theirPoint] = $this->pointOf($this->userWithRole('salesperson'), 'Harmony');
        $theirSample = $this->reading($theirClient, $theirPoint, ['Fe' => '10'], today()->format('Y-m-d'));
        [$myClient] = $this->pointOf($this->sales, 'Exxaro');
        $this->actingAs($this->sales);

        $this->get("/clients/{$theirClient->id}/readings/{$theirSample->id}")->assertNotFound();
        $this->get("/clients/{$myClient->id}/readings/{$theirSample->id}")->assertNotFound();
        $this->get("/clients/{$myClient->id}/sample-points/{$theirPoint->id}")->assertNotFound();
        $this->post("/clients/{$myClient->id}/sample-points/{$theirPoint->id}/readings", ['sample_date' => today()->format('Y-m-d')])->assertNotFound();
        $this->get("/clients/{$theirClient->id}/plants/{$theirPlant->id}/oil/new")->assertNotFound();
        $this->get('/oil?show=all')->assertOk()->assertDontSee('Harmony');
    }

    public function test_approval_numbers_the_report_and_stores_a_real_pdf(): void
    {
        [$client, , , $point] = $this->pointOf($this->sales);
        $sample = $this->reading($client, $point, ['Fe' => '120', 'visc40' => '330'], today()->subDays(30)->format('Y-m-d'));
        $this->actingAs($this->manager);

        $this->post("/clients/{$client->id}/readings/{$sample->id}/approve", ['interpretation' => ''])->assertSessionHasErrors('interpretation');

        $this->post("/clients/{$client->id}/readings/{$sample->id}/approve", [
            'interpretation' => 'Iron is rising: early gear wear.', 'recommendations' => 'Resample in 250 hours.',
        ])->assertRedirect();
        $sample->refresh();
        $this->assertSame('approved', $sample->status);
        $this->assertSame('OIL-'.now()->format('Y').'-0001', $sample->report_no);
        $this->assertSame($this->manager->id, $sample->approved_by);
        Storage::disk('local')->assertExists($sample->report_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($sample->report_path));

        // Approved readings can't be edited, only reopened.
        $this->get("/clients/{$client->id}/readings/{$sample->id}/edit")->assertForbidden();
        $download = $this->get("/clients/{$client->id}/readings/{$sample->id}/report")->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $download->headers->get('Content-Type'));
        $this->get("/clients/{$client->id}/readings/{$sample->id}/report?view=html")->assertOk()
            ->assertSee('Oil analysis report')->assertSee('Iron is rising')->assertSee('Mill A')->assertSee('±10% caution, ±20% critical of 320 cSt new oil');

        // The salesperson whose client it is can see and download it too.
        $this->actingAs($this->sales)->get("/clients/{$client->id}/readings/{$sample->id}/report")->assertOk();

        // The next report gets the next number; reopening keeps a number.
        $second = $this->actingAs($this->sales)->reading($client, $point, ['Fe' => '90'], today()->format('Y-m-d'));
        $this->actingAs($this->manager)->post("/clients/{$client->id}/readings/{$second->id}/approve", ['interpretation' => 'OK'])->assertRedirect();
        $this->assertSame('OIL-'.now()->format('Y').'-0002', $second->fresh()->report_no);

        $this->post("/clients/{$client->id}/readings/{$sample->id}/reopen")->assertRedirect();
        $this->assertSame('review', $sample->fresh()->status);
        $this->put("/clients/{$client->id}/readings/{$sample->id}", ['sample_date' => today()->subDays(30)->format('Y-m-d'), 'values' => ['Fe' => '210']])->assertRedirect();
        $this->assertSame('critical', $sample->fresh()->severity);
        $this->post("/clients/{$client->id}/readings/{$sample->id}/approve", ['interpretation' => 'Corrected'])->assertRedirect();
        $this->assertSame('OIL-'.now()->format('Y').'-0001', $sample->fresh()->report_no);
    }

    public function test_drafts_have_no_downloadable_report(): void
    {
        [$client, , , $point] = $this->pointOf($this->sales);
        $sample = $this->reading($client, $point, ['Fe' => '10'], today()->format('Y-m-d'));

        $this->actingAs($this->sales)->get("/clients/{$client->id}/readings/{$sample->id}/report")->assertForbidden();
        $this->actingAs($this->manager)->get("/clients/{$client->id}/readings/{$sample->id}/report")->assertOk()->assertSee('(draft)');
    }

    public function test_trends_show_every_reading_and_the_change_since_the_last(): void
    {
        [$client, , , $point] = $this->pointOf($this->admin);
        $this->actingAs($this->admin);
        $this->reading($client, $point, ['Fe' => '40', 'Si' => '10'], today()->subDays(90)->format('Y-m-d'));
        $this->reading($client, $point, ['Fe' => '60', 'Si' => '10.2'], today()->subDays(45)->format('Y-m-d'));
        $latest = $this->reading($client, $point, ['Fe' => '110', 'Si' => '8'], today()->format('Y-m-d'));

        $page = $this->get("/clients/{$client->id}/sample-points/{$point->id}")->assertOk();
        $page->assertSee('Trends')->assertSee('Iron (Fe)')->assertSee('caution 100')->assertSee('critical 200');
        $this->assertSame(3, substr_count((string) $page->getContent(), 'Open</a>'));

        $changes = app(TrendService::class)->compare($latest->load('values'), $latest->previous());
        $this->assertSame('worse', $changes['Fe']['trend']);
        $this->assertSame('better', $changes['Si']['trend']);
        $this->get("/clients/{$client->id}/readings/{$latest->id}")->assertSee('▲ 83%');
    }

    public function test_limits_can_be_changed_and_overridden_for_one_client(): void
    {
        [$clientA, , , $pointA] = $this->pointOf($this->admin, 'Client A');
        [$clientB, , , $pointB] = $this->pointOf($this->admin, 'Client B');
        $this->actingAs($this->manager);

        $this->get('/settings/oil?application=gearbox')->assertOk()->assertSee('Iron (Fe)')->assertSee('≥ 100 caution, ≥ 200 critical');

        $this->post('/settings/oil/limits', [
            'application' => 'gearbox', 'parameter' => 'Fe', 'customer_id' => $clientA->id, 'direction' => 'upper',
            'caution_max' => 50, 'critical_max' => 40,
        ])->assertSessionHasErrors('critical_max');
        $this->post('/settings/oil/limits', [
            'application' => 'gearbox', 'parameter' => 'Fe', 'customer_id' => $clientA->id, 'direction' => 'upper',
            'caution_max' => 50, 'critical_max' => 80, 'source' => 'OEM manual',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin);
        $a = $this->reading($clientA, $pointA, ['Fe' => '60'], today()->format('Y-m-d'));
        $b = $this->reading($clientB, $pointB, ['Fe' => '60'], today()->format('Y-m-d'));
        $this->assertSame('caution', $a->severity, 'Client A\'s own, stricter limit applies.');
        $this->assertSame('normal', $b->severity, 'Everyone else keeps the default.');

        // Editing a limit keeps the client and parameter.
        $limit = OilLimit::where('customer_id', $clientA->id)->firstOrFail();
        $this->actingAs($this->manager)->put("/settings/oil/limits/{$limit->id}", ['direction' => 'upper', 'caution_max' => 70, 'critical_max' => 90])->assertRedirect();
        $this->assertSame(70.0, (float) $limit->fresh()->caution_max);
        $this->assertSame($clientA->id, $limit->fresh()->customer_id);
    }

    public function test_changing_the_sample_point_rejudges_open_readings_only(): void
    {
        [$client, , , $point] = $this->pointOf($this->admin);
        $this->actingAs($this->admin);
        $approved = $this->reading($client, $point, ['visc40' => '250'], today()->subDays(10)->format('Y-m-d'));
        $this->post("/clients/{$client->id}/readings/{$approved->id}/approve", ['interpretation' => 'Thin oil']);
        $open = $this->reading($client, $point, ['visc40' => '250'], today()->format('Y-m-d'));
        $this->assertSame('critical', $open->severity);   // 250 vs ISO VG 320 = -22%

        $this->put("/clients/{$client->id}/sample-points/{$point->id}", ['name' => 'Main gearbox', 'application' => 'gearbox', 'iso_vg' => 220, 'is_active' => '1'])->assertRedirect();

        $this->assertSame('caution', $open->fresh()->severity);        // 250 vs 220 = +13.6%
        $this->assertSame('critical', $approved->fresh()->severity, 'An approved report keeps what it was judged with.');
    }

    public function test_deleting_and_restoring_a_reading_is_logged(): void
    {
        [$client, , , $point] = $this->pointOf($this->admin);
        $this->actingAs($this->admin);
        $sample = $this->reading($client, $point, ['Fe' => '10'], today()->format('Y-m-d'));

        $this->actingAs($this->manager)->delete("/clients/{$client->id}/readings/{$sample->id}")->assertRedirect();
        $this->assertSoftDeleted('oil_samples', ['id' => $sample->id]);
        $this->actingAs($this->admin)->get("/clients/{$client->id}")->assertSee('Oil reading');
        $this->post("/clients/restore/oil_sample/{$sample->id}")->assertRedirect();
        $this->assertNotSoftDeleted('oil_samples', ['id' => $sample->id]);
        $this->assertSame(['added', 'deleted', 'restored'], ClientChange::where('subject_type', 'oil_sample')->where('action', '!=', 'edited')->pluck('action')->all());
    }

    public function test_the_oil_overview_lists_what_needs_attention(): void
    {
        [$client, , , $point] = $this->pointOf($this->admin);
        $this->actingAs($this->admin);
        $this->reading($client, $point, ['Fe' => '10'], today()->subDays(5)->format('Y-m-d'), 'draft');
        $this->reading($client, $point, ['Fe' => '250'], today()->format('Y-m-d'));

        $this->actingAs($this->manager)->get('/oil')->assertOk()->assertSee('Waiting for review')->assertSee('Critical')->assertSee('Main gearbox');
        $this->get('/oil?show=drafts')->assertOk()->assertSee('Draft');
        $this->actingAs($this->manager)->get("/clients/{$client->id}/assets/".ClientAsset::first()->id)->assertOk()->assertSee('Add oil analysis')->assertSee('Main gearbox');
    }
}

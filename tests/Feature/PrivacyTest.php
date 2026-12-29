<?php

namespace Tests\Feature;

use App\Models\AttendanceDay;
use App\Models\AttendanceImport;
use App\Models\EmployeeDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\VehicleDocument;
use App\Services\AttendanceCsvImporter;
use App\Services\AttendanceMailboxImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InstallsIsoSchema;
use Tests\Support\UsesTemporaryStorage;
use Tests\TestCase;

/**
 * v3.6.1: people only see their own attendance, sensitive documents are for
 * the System Administrator, uploads are encrypted, and attendance emails are
 * only deleted once every row was imported.
 */
class PrivacyTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;
    use UsesTemporaryStorage;

    private User $admin;

    private User $director;

    private User $manager;

    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useTemporaryStorage();
        $this->installIsoSchema();
        $this->admin = $this->userWithRole('system-administrator');
        $this->director = $this->userWithRole('director');
        $this->manager = $this->userWithRole('manager');
        $this->employee = $this->userWithRole('employee');
        $this->director->update(['name' => 'Dina Director', 'employee_code' => (string) $this->employee->id]);
        $this->employee->update(['name' => 'Eddie Employee']);
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryStorage();
        parent::tearDown();
    }

    private function importDay(User $user, string $date, string $in = '10:00:00', string $out = '15:30:00'): void
    {
        app(AttendanceCsvImporter::class)->importString(
            "Name,Time,Attendance Status\n{$user->name},$date $in,Check-in\n{$user->name},$date $out,Check-out\n",
            ['source' => 'upload', 'filename' => 'a.csv']
        );
    }

    public function test_an_employee_only_sees_their_own_attendance(): void
    {
        $date = now()->toDateString();
        $this->importDay($this->director, $date);
        $this->importDay($this->employee, $date);

        $this->actingAs($this->employee);
        foreach (['/attendance', "/attendance?employee_id={$this->director->id}", '/attendance?search=Dina', '/calendar', '/'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('Dina Director');
        }
        $this->get('/attendance')->assertSee('My attendance')->assertSee('10:00:00')
            ->assertDontSee('Import History')->assertDontSee('Employees Present');

        $this->get('/attendance/id-'.$this->director->id)->assertNotFound();
        $this->get('/attendance/'.$this->director->email)->assertNotFound();
        $this->get('/attendance/imports')->assertForbidden();
        $this->get('/attendance/id-'.$this->employee->id)->assertOk()->assertSee('Eddie Employee');
    }

    public function test_managers_and_directors_still_see_everyone(): void
    {
        $date = now()->subDay()->toDateString();
        $this->importDay($this->employee, $date);

        foreach ([$this->manager, $this->director, $this->admin] as $user) {
            // Dates are stored with a time on SQLite, so give the range room.
            $this->actingAs($user)->get('/attendance?date_from='.now()->subDays(3)->toDateString().'&date_to='.now()->addDay()->toDateString())
                ->assertOk()->assertSee('Eddie Employee');
            $this->get('/attendance/id-'.$this->employee->id)->assertOk()->assertSee('Eddie Employee');
            $this->get('/attendance/imports')->assertOk();
        }
    }

    public function test_links_open_the_right_persons_attendance(): void
    {
        // The director's employee code equals the employee's user id.
        $this->importDay($this->employee, now()->toDateString());
        $url = route('attendance.show', $this->employee->fresh()->attendanceRouteKey());

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('<h2 style="margin:0">Eddie Employee</h2>', false);
        $this->get('/attendance/'.$this->employee->id)->assertSee('<h2 style="margin:0">Dina Director</h2>', false);
        $this->get('/calendar')->assertOk()->assertSee('/attendance/id-'.$this->employee->id.'?', false);
        $this->get('/employees/'.$this->employee->id)->assertOk()->assertSee('/attendance/id-'.$this->employee->id.'?', false);
    }

    public function test_only_the_system_administrator_opens_sensitive_documents(): void
    {
        foreach (['medical', 'sick_note', 'warning', 'certificate'] as $type) {
            // Managers may still upload them.
            $this->actingAs($this->manager)->post("/employees/{$this->employee->id}/documents", [
                'document_type' => $type, 'title' => "Title $type", 'notes' => "Private $type", 'has_expiry' => 1, 'expires_at' => now()->addDays(3)->toDateString(),
                'attachment' => UploadedFile::fake()->createWithContent("file-$type.txt", "Contents of $type"),
            ])->assertSessionHasNoErrors()->assertRedirect();
        }

        foreach (EmployeeDocument::all() as $document) {
            $url = "/employee-documents/{$document->id}/download";
            $response = $this->actingAs($this->admin)->get($url)->assertOk();
            $this->assertSame("Contents of {$document->document_type}", $response->streamedContent());
            $this->assertStringContainsString("file-{$document->document_type}.txt", $response->headers->get('Content-Disposition'));

            foreach ([$this->manager, $this->director] as $user) {
                $this->actingAs($user)->get($url)->assertStatus($document->document_type === 'certificate' ? 200 : 403);
            }
            $this->actingAs($this->employee)->get($url)->assertForbidden();
        }

        foreach (["/employees/{$this->employee->id}", '/employee-documents/reminders'] as $page) {
            $this->actingAs($this->manager)->get($page)->assertOk()
                ->assertSee('Title medical')->assertSee('Administrator only')->assertSee('file-certificate.txt')
                ->assertDontSee('file-medical.txt')->assertDontSee('Private medical');
        }
    }

    public function test_uploads_are_encrypted_and_older_plain_files_still_open(): void
    {
        $this->actingAs($this->admin)->post("/employees/{$this->employee->id}/documents", [
            'document_type' => 'certificate', 'title' => 'C', 'attachment' => UploadedFile::fake()->createWithContent('c.txt', 'PLAIN TEXT'),
        ])->assertRedirect();
        $vehicleId = DB::table('vehicles')->insertGetId(['make' => 'Toyota', 'model' => 'Hilux', 'odo' => 1, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->post("/vehicles/$vehicleId/documents", [
            'document_type' => array_key_first(VehicleDocument::TYPES), 'title' => 'V', 'attachment' => UploadedFile::fake()->createWithContent('v.txt', 'PLAIN TEXT'),
        ])->assertSessionHasNoErrors()->assertRedirect();

        foreach ([[EmployeeDocument::firstOrFail(), '/employee-documents/'], [VehicleDocument::firstOrFail(), '/vehicle-documents/']] as [$document, $url]) {
            $this->assertStringStartsWith('encrypted-attachments/', $document->file_path);
            $this->assertStringNotContainsString('PLAIN TEXT', Storage::get($document->file_path));
            $this->assertStringNotContainsString(base64_encode('PLAIN TEXT'), Storage::get($document->file_path));
            $this->assertSame('PLAIN TEXT', $this->get($url.$document->id.'/download')->assertOk()->streamedContent());

            Storage::put('employee-documents/1/old.txt', 'OLD FILE');
            $document->update(['file_path' => 'employee-documents/1/old.txt']);
            $this->assertSame('OLD FILE', $this->get($url.$document->id.'/download')->assertOk()->streamedContent());

            $document->update(['file_path' => 'employee-documents/1/gone.txt']);
            $this->get($url.$document->id.'/download')->assertNotFound();
        }
    }

    public function test_attendance_emails_are_only_complete_when_every_row_was_imported(): void
    {
        $mailbox = app(AttendanceMailboxImporter::class);
        $meta = ['source' => 'email', 'source_identifier' => '<1@test>'];
        $csv = fn (string $name) => "Name,Time,Attendance Status\n$name,2026-12-01 06:00:00,Check-in\n";
        $file = fn (string $content) => ['filename' => 'a.csv', 'content' => $content];

        $this->assertTrue($mailbox->importAttachments([$file($csv('Eddie Employee'))], ['source_identifier' => '<0@test>'] + $meta)['complete']);
        $this->assertFalse($mailbox->importAttachments([], $meta)['complete']);
        $this->assertFalse($mailbox->importAttachments([$file('')], $meta)['complete'], 'An empty file');
        $this->assertFalse($mailbox->importAttachments([$file("Wrong,Headers\n1,2\n")], $meta)['complete'], 'An unknown format');
        $this->assertFalse($mailbox->importAttachments([$file($csv('Eddie Employee')), $file($csv('Nobody Known'))], $meta)['complete'], 'One of two files');

        $this->assertCount(1, AttendanceImport::needingAttention());
        $this->actingAs($this->manager)->get('/attendance/imports')->assertOk()->assertSee('Needs attention')->assertSee(AttendanceImport::EMAIL_KEPT);

        // Fetched again once the employee exists: complete, and off the list.
        User::factory()->create(['name' => 'Nobody Known', 'status' => 'active']);
        $this->assertTrue($mailbox->importAttachments([$file($csv('Nobody Known'))], $meta)['complete']);
        $this->assertCount(0, AttendanceImport::needingAttention());
        $this->get('/attendance/imports')->assertOk()->assertDontSee('Needs attention');
    }

    public function test_an_unexpected_import_error_keeps_the_email_and_is_recorded(): void
    {
        $this->mock(AttendanceCsvImporter::class)->shouldReceive('importString')->andThrow(new \RuntimeException('boom'));

        $result = app(AttendanceMailboxImporter::class)->importAttachments([['filename' => 'a.csv', 'content' => 'x']], ['source' => 'email', 'source_identifier' => 'x']);

        $this->assertFalse($result['complete']);
        $this->assertSame('failed', AttendanceImport::firstOrFail()->status);
    }

    public function test_dashboard_links_only_open_pages_the_person_may_see(): void
    {
        foreach (['employee' => [false, false], 'manager' => [true, false], 'system-administrator' => [true, true]] as $role => [$employees, $roles]) {
            $page = $this->actingAs($this->userWithRole($role))->get('/')->assertOk();
            foreach ([[$employees, 'employees.index'], [$roles, 'roles.index']] as [$visible, $route]) {
                $link = '<a class="dash-open" href="'.route($route).'">';
                $visible ? $page->assertSee($link, false) : $page->assertDontSee($link, false);
            }
        }
    }

    public function test_the_migration_gives_existing_sites_the_permissions_once(): void
    {
        $slugs = ['attendance.view_all', 'employee_documents.view_sensitive'];
        Permission::whereIn('slug', $slugs)->get()->each(function (Permission $permission) {
            DB::table('permission_role')->where('permission_id', $permission->id)->delete();
            $permission->delete();
        });
        $migration = require database_path('migrations/2026_12_29_000000_add_privacy_permissions.php');
        $holders = fn (string $slug) => Role::whereHas('permissions', fn ($query) => $query->where('slug', $slug))->orderBy('slug')->pluck('slug')->all();

        $migration->up();
        $this->assertSame(['director', 'manager', 'system-administrator'], $holders($slugs[0]));
        $this->assertSame(['system-administrator'], $holders($slugs[1]));

        // Running it again keeps changes made in the role editor since.
        Role::where('slug', 'manager')->first()->permissions()->detach(Permission::where('slug', $slugs[0])->value('id'));
        $migration->up();
        $this->assertSame(['director', 'system-administrator'], $holders($slugs[0]));
        $this->assertSame(1, Permission::where('slug', $slugs[0])->count());
        $this->assertSame(0, AttendanceDay::count());
    }
}

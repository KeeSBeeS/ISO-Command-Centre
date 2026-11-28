<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\InstallsIsoSchema;
use Tests\TestCase;

/**
 * v3.2.0: nobody can give themselves or others more access than they have,
 * and only the System Administrator can touch System Administrator accounts.
 */
class AccessControlTest extends TestCase
{
    use InstallsIsoSchema;
    use RefreshDatabase;

    private User $admin;

    private User $manager;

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
        $this->givePermission('manager', 'roles.view');
        $this->givePermission('manager', 'roles.edit');
        $this->givePermission('manager', 'roles.create');
        $this->givePermission('manager', 'permissions.manage');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg(storage_path()));
        parent::tearDown();
    }

    private function givePermission(string $roleSlug, string $permissionSlug): void
    {
        Role::where('slug', $roleSlug)->first()->permissions()->syncWithoutDetaching(
            [Permission::where('slug', $permissionSlug)->value('id')]
        );
    }

    private function roleId(string $slug): int
    {
        return (int) Role::where('slug', $slug)->value('id');
    }

    /** The fields the employee form always sends. */
    private function employeeForm(User $user, array $extra = []): array
    {
        return array_merge([
            'name' => $user->name,
            'email' => $user->email,
            'status' => 'active',
            'role_ids' => $user->roles()->pluck('roles.id')->all(),
        ], $extra);
    }

    private function roleSlugs(User $user): array
    {
        return $user->fresh()->roles()->pluck('slug')->sort()->values()->all();
    }

    public function test_a_manager_cannot_make_themselves_system_administrator(): void
    {
        $this->actingAs($this->manager)->put("/employees/{$this->manager->id}", $this->employeeForm($this->manager, [
            'role_ids' => [$this->roleId('manager'), $this->roleId('system-administrator'), $this->roleId('director')],
        ]))->assertRedirect();

        $this->assertSame(['manager'], $this->roleSlugs($this->manager));
        $this->assertFalse($this->manager->fresh()->isSystemAdministrator());
    }

    public function test_a_manager_can_still_edit_their_own_details(): void
    {
        $this->actingAs($this->manager)->put("/employees/{$this->manager->id}", $this->employeeForm($this->manager, [
            'name' => 'New Name',
        ]))->assertRedirect();

        $this->assertSame('New Name', $this->manager->fresh()->name);
    }

    public function test_a_manager_cannot_give_anyone_a_role_at_or_above_their_own(): void
    {
        $employee = $this->userWithRole('employee');

        foreach (['system-administrator', 'director', 'manager'] as $slug) {
            $this->actingAs($this->manager)->put("/employees/{$employee->id}", $this->employeeForm($employee, [
                'role_ids' => [$this->roleId('employee'), $this->roleId($slug)],
            ]))->assertSessionHasErrors('role_ids');

            $this->assertSame(['employee'], $this->roleSlugs($employee), "Could give $slug.");
        }
    }

    public function test_a_manager_can_give_roles_below_their_own(): void
    {
        $auditor = Role::create(['name' => 'Auditor', 'slug' => 'auditor', 'level' => 20, 'is_system' => false]);
        $employee = $this->userWithRole('employee');

        $this->actingAs($this->manager)->put("/employees/{$employee->id}", $this->employeeForm($employee, [
            'role_ids' => [$this->roleId('employee'), $auditor->id],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['auditor', 'employee'], $this->roleSlugs($employee));
    }

    public function test_a_manager_cannot_create_a_user_with_a_higher_role(): void
    {
        $this->actingAs($this->manager)->post('/employees', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'status' => 'active',
            'role_ids' => [$this->roleId('system-administrator')],
        ])->assertSessionHasErrors('role_ids');

        $this->assertDatabaseMissing('users', ['email' => 'sneaky@example.com']);
    }

    public function test_a_manager_cannot_touch_a_system_administrator_or_a_director(): void
    {
        $director = $this->userWithRole('director');

        foreach ([$this->admin, $director] as $target) {
            $this->actingAs($this->manager)->get("/employees/{$target->id}/edit")->assertForbidden();
            $this->actingAs($this->manager)->put("/employees/{$target->id}", $this->employeeForm($target, [
                'status' => 'inactive', 'password' => 'takeover-password',
            ]))->assertForbidden();
            $this->actingAs($this->manager)->delete("/employees/{$target->id}")->assertForbidden();
            $this->assertSame('active', $target->fresh()->status);
        }
    }

    public function test_the_edit_button_is_hidden_for_people_out_of_reach(): void
    {
        $this->actingAs($this->manager)->get("/employees/{$this->admin->id}")
            ->assertOk()->assertDontSee('Edit Employee')->assertDontSee('Deactivate');
    }

    public function test_direct_permissions_are_limited_to_what_you_hold_and_others_are_kept(): void
    {
        $employee = $this->userWithRole('employee');
        $updates = Permission::where('slug', 'platform_updates.manage')->value('id');
        $employee->directPermissions()->attach($updates);

        // Adding a permission the manager lacks is refused.
        $coreSettings = Permission::where('slug', 'core_settings.manage')->value('id');
        $this->actingAs($this->manager)->put("/employees/{$employee->id}", $this->employeeForm($employee, [
            'direct_permission_ids' => [$updates, $coreSettings],
        ]))->assertSessionHasErrors('direct_permission_ids');

        // Saving the form (locked boxes are not sent) keeps the permission
        // the manager cannot see, and adds one the manager holds.
        $vehicles = Permission::where('slug', 'vehicle.view')->value('id');
        $this->actingAs($this->manager)->put("/employees/{$employee->id}", $this->employeeForm($employee, [
            'direct_permission_ids' => [$vehicles],
        ]))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['platform_updates.manage', 'vehicle.view'],
            $employee->fresh()->directPermissions()->pluck('slug')->all()
        );
    }

    public function test_a_manager_can_only_edit_roles_below_their_own(): void
    {
        foreach (['system-administrator', 'director', 'manager'] as $slug) {
            $this->actingAs($this->manager)->get("/roles/{$this->roleId($slug)}/edit")->assertForbidden();
        }

        $this->actingAs($this->manager)->get("/roles/{$this->roleId('employee')}/edit")->assertOk();
    }

    public function test_a_manager_cannot_raise_a_role_or_give_it_permissions_they_lack(): void
    {
        $employeeRole = Role::where('slug', 'employee')->first();
        $form = fn (array $extra) => array_merge([
            'name' => $employeeRole->name, 'level' => 10,
            'permission_ids' => $employeeRole->permissions()->pluck('permissions.id')->all(),
        ], $extra);

        $this->actingAs($this->manager)->put("/roles/{$employeeRole->id}", $form(['level' => 70]))
            ->assertSessionHasErrors('level');

        $updates = Permission::where('slug', 'platform_updates.manage')->value('id');
        $this->actingAs($this->manager)->put("/roles/{$employeeRole->id}", $form([
            'permission_ids' => array_merge($employeeRole->permissions()->pluck('permissions.id')->all(), [$updates]),
        ]))->assertSessionHasErrors('permission_ids');

        $this->actingAs($this->manager)->post('/roles', ['name' => 'Boss', 'level' => 150])
            ->assertSessionHasErrors('level');

        $this->assertSame(10, (int) $employeeRole->fresh()->level);
        $this->assertFalse($employeeRole->fresh()->permissions()->where('slug', 'platform_updates.manage')->exists());
    }

    public function test_the_system_administrator_keeps_full_control(): void
    {
        $director = $this->userWithRole('director');

        $this->actingAs($this->admin)->put("/employees/{$director->id}", $this->employeeForm($director, [
            'role_ids' => [$this->roleId('director'), $this->roleId('system-administrator')],
        ]))->assertSessionHasNoErrors();
        $this->assertTrue($director->fresh()->isSystemAdministrator());

        $this->actingAs($this->admin)->get("/roles/{$this->roleId('system-administrator')}/edit")->assertOk();
    }

    public function test_the_system_administrator_cannot_lock_themselves_out(): void
    {
        $this->actingAs($this->admin)->put("/employees/{$this->admin->id}", $this->employeeForm($this->admin, [
            'role_ids' => [$this->roleId('director')],
        ]))->assertSessionHasErrors('role_ids');

        $this->actingAs($this->admin)->put("/employees/{$this->admin->id}", $this->employeeForm($this->admin, [
            'status' => 'inactive',
        ]))->assertSessionHasErrors('status');

        $this->assertTrue($this->admin->fresh()->isSystemAdministrator());
        $this->assertSame('active', $this->admin->fresh()->status);
    }

    public function test_an_inactive_system_administrator_gets_no_access(): void
    {
        $this->admin->update(['status' => 'inactive']);

        $this->actingAs($this->admin->fresh())->get('/roles')->assertForbidden();
    }

    public function test_login_is_locked_for_a_minute_after_five_wrong_passwords(): void
    {
        RateLimiter::clear('login:'.strtolower($this->manager->email).'|127.0.0.1');
        $this->manager->update(['password' => bcrypt('correct-password')]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $this->manager->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'Invalid email or password.']);
        }

        $this->post('/login', ['email' => $this->manager->email, 'password' => 'correct-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));

        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $this->manager->email, 'password' => 'correct-password']);
        $this->assertAuthenticatedAs($this->manager);
    }
}

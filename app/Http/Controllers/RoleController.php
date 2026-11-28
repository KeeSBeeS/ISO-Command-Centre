<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index()
    {
        return view('roles.index', [
            'roles' => Role::withCount(['users', 'permissions'])->orderByDesc('level')->orderBy('name')->paginate(20),
        ]);
    }

    public function create()
    {
        return view('roles.create', [
            'role' => new Role(['level' => 10, 'is_system' => false]),
            'permissions' => Permission::orderBy('module')->orderBy('name')->get()->groupBy('module'),
            'selectedPermissions' => [],
            'grantablePermissionIds' => auth()->user()->grantablePermissionIds(),
            'maxLevel' => $this->maxLevelFor(auth()->user()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->checkLevel($request->user(), (int) $data['level']);
        $permissionIds = $this->checkedPermissions($request->user(), $data, []);
        $role = Role::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'level' => $data['level'] ?? 10,
            'is_system' => false,
        ]);

        $role->permissions()->sync($permissionIds);

        return redirect()->route('roles.index')->with('success', 'Role created.');
    }

    public function edit(Request $request, Role $role)
    {
        $this->authorizeRole($request->user(), $role);
        $role->load('permissions');

        return view('roles.edit', [
            'role' => $role,
            'permissions' => Permission::orderBy('module')->orderBy('name')->get()->groupBy('module'),
            'selectedPermissions' => $role->permissions->pluck('id')->all(),
            'grantablePermissionIds' => $request->user()->grantablePermissionIds(),
            'maxLevel' => $this->maxLevelFor($request->user()),
        ]);
    }

    public function update(Request $request, Role $role)
    {
        $this->authorizeRole($request->user(), $role);
        $data = $this->validated($request, $role->id);
        $this->checkLevel($request->user(), (int) $data['level']);
        $permissionIds = $this->checkedPermissions(
            $request->user(),
            $data,
            $role->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id)->all()
        );

        // The System Administrator role always keeps the top level.
        if ($role->slug === User::SYSTEM_ADMINISTRATOR) {
            $data['level'] = max((int) $data['level'], (int) Role::max('level'));
        }

        $role->update([
            'name' => $data['name'],
            'slug' => $role->is_system ? $role->slug : Str::slug($data['name']),
            'description' => $data['description'] ?? null,
            'level' => $data['level'] ?? $role->level,
        ]);

        $role->permissions()->sync($permissionIds);

        return redirect()->route('roles.index')->with('success', 'Role updated.');
    }

    public function destroy(Request $request, Role $role)
    {
        $this->authorizeRole($request->user(), $role);

        if ($role->is_system) {
            return back()->withErrors(['role' => 'System roles cannot be deleted.']);
        }

        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Role deleted.');
    }

    private function authorizeRole(User $user, Role $role): void
    {
        abort_unless($user->canManageRole($role), 403, 'You can only change roles ranked below your own.');
    }

    /** The highest level this person may give a role: below their own, or anything for the System Administrator. */
    private function maxLevelFor(User $user): int
    {
        return $user->isSystemAdministrator() ? 200 : max(1, $user->highestRoleLevel() - 1);
    }

    private function checkLevel(User $user, int $level): void
    {
        if (!$user->isSystemAdministrator() && $level >= $user->highestRoleLevel()) {
            throw ValidationException::withMessages(['level' => 'A role you create or edit must be ranked below your own (level '.$user->highestRoleLevel().').']);
        }
    }

    /**
     * Permissions the role ends up with. Adding a permission the person does
     * not hold is refused; ones outside their reach are kept as they were.
     */
    private function checkedPermissions(User $user, array $data, array $current): array
    {
        $requested = array_map('intval', $data['permission_ids'] ?? []);
        if ($user->isSystemAdministrator()) {
            return $requested;
        }

        $reach = $user->grantablePermissionIds();
        if (array_diff(array_diff($requested, $current), $reach) !== []) {
            throw ValidationException::withMessages(['permission_ids' => 'You cannot give a role a permission you do not have yourself.']);
        }

        return array_values(array_unique(array_merge(array_intersect($requested, $reach), array_diff($current, $reach))));
    }

    private function validated(Request $request, ?int $ignoreRoleId = null): array
    {
        $unique = 'unique:roles,name';
        if ($ignoreRoleId) {
            $unique .= ',' . $ignoreRoleId;
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255', $unique],
            'description' => ['nullable', 'string'],
            'level' => ['required', 'integer', 'min:1', 'max:200'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);
    }
}

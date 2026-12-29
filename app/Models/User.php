<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Models\DashboardWidgetPreference;
use App\Models\LeaveRequest;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'attendance_name',
        'email',
        'password',
        'employee_code',
        'phone',
        'position',
        'status',
        'must_change_password',
        'password_changed_at',
        'credentials_emailed_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'must_change_password' => 'boolean',
        'password_changed_at' => 'datetime',
        'credentials_emailed_at' => 'datetime',
    ];

    public function profile()
    {
        return $this->hasOne(EmployeeProfile::class);
    }

    public function departments()
    {
        return $this->belongsToMany(Department::class)->withTimestamps();
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    public function directPermissions()
    {
        return $this->belongsToMany(Permission::class, 'permission_user')->withTimestamps();
    }

    public function attendanceDays()
    {
        return $this->hasMany(AttendanceDay::class);
    }

    public function attendanceRawRecords()
    {
        return $this->hasMany(AttendanceRawRecord::class);
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class);
    }

    public function vehicleAssignments()
    {
        return $this->hasMany(VehicleAssignment::class);
    }

    public function currentVehicleAssignments()
    {
        return $this->hasMany(VehicleAssignment::class)->where('status', 'active');
    }

    public function assignedVehicles()
    {
        return $this->belongsToMany(Vehicle::class, 'vehicle_assignments')
            ->withPivot(['assigned_at', 'unassigned_at', 'status', 'policy_warning', 'notes'])
            ->withTimestamps();
    }

    public function dashboardWidgetPreferences()
    {
        return $this->hasMany(DashboardWidgetPreference::class);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function hasRole(string $slug): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('slug', $slug);
        }

        return $this->roles()->where('slug', $slug)->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->hasRole('system-administrator')) {
            return true;
        }

        if (Schema::hasTable('permission_user') && $this->directPermissions()->where('slug', $permission)->exists()) {
            return true;
        }

        return $this->roles()
            ->whereHas('permissions', function ($query) use ($permission) {
                $query->where('slug', $permission);
            })
            ->exists();
    }

    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /** Without attendance.view_all, people only see their own attendance. */
    public function canViewAttendanceOf(?User $employee): bool
    {
        return ($employee && $employee->is($this)) || $this->hasPermission('attendance.view_all');
    }

    /**
     * How /attendance/{employee} addresses this person. People without an
     * employee code use "id-5", so their id can't be mistaken for a code.
     */
    public function attendanceRouteKey(): string
    {
        return (string) ($this->employee_code ?: 'id-'.$this->id);
    }

    public const SYSTEM_ADMINISTRATOR = 'system-administrator';

    public function isSystemAdministrator(): bool
    {
        return $this->hasRole(self::SYSTEM_ADMINISTRATOR);
    }

    /**
     * The level of the person's highest role (0 without roles). Levels rank
     * roles: people may only hand out roles ranked below their own.
     */
    public function highestRoleLevel(): int
    {
        return (int) $this->roles()->max('roles.level');
    }

    /**
     * Whether this person may change someone's details, access or status.
     * The System Administrator may change anyone. Everyone else may only
     * change people ranked below them, never a System Administrator.
     * Changing your own basic details is handled by the caller.
     */
    public function canManageUser(User $target): bool
    {
        if ($this->isSystemAdministrator()) {
            return true;
        }

        if ($target->is($this) || $target->isSystemAdministrator()) {
            return false;
        }

        return $target->highestRoleLevel() < $this->highestRoleLevel();
    }

    /** Whether this person may edit a role's details and permissions. */
    public function canManageRole(Role $role): bool
    {
        if ($this->isSystemAdministrator()) {
            return true;
        }

        return $role->slug !== self::SYSTEM_ADMINISTRATOR && (int) $role->level < $this->highestRoleLevel();
    }

    /** Role ids this person may give to or take from others. */
    public function assignableRoleIds(): array
    {
        if ($this->isSystemAdministrator()) {
            return Role::pluck('id')->all();
        }

        return Role::where('slug', '!=', self::SYSTEM_ADMINISTRATOR)
            ->where('level', '<', $this->highestRoleLevel())
            ->pluck('id')
            ->all();
    }

    /** Permission ids this person may hand out: only what they hold themselves. */
    public function grantablePermissionIds(): array
    {
        return $this->effectivePermissions()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function effectivePermissions()
    {
        if ($this->hasRole('system-administrator') && Schema::hasTable('permissions')) {
            return Permission::orderBy('module')->orderBy('name')->get();
        }

        $rolePermissions = $this->roles()->with('permissions')->get()->flatMap->permissions;
        $directPermissions = Schema::hasTable('permission_user') ? $this->directPermissions()->get() : collect();

        return $rolePermissions
            ->merge($directPermissions)
            ->unique('slug')
            ->sortBy(['module', 'name'])
            ->values();
    }
}

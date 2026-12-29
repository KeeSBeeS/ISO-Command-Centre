<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v3.6.1: "attendance.view" now only shows a person's own attendance.
 * Seeing everyone's needs attendance.view_all, and opening medical documents,
 * sick notes and warnings needs employee_documents.view_sensitive.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['slug' => 'attendance.view_all', 'name' => 'View All Attendance', 'module' => 'Attendance', 'description' => 'View the attendance of every employee and the import history. Without it, people only see their own.'],
        ['slug' => 'employee_documents.view_sensitive', 'name' => 'Open Sensitive Documents', 'module' => 'Employee Documents', 'description' => 'Open medical documents, sick notes and warnings. System Administrator only by default.'],
    ];

    /** Who gets what. Only the System Administrator gets the sensitive documents. */
    private const GRANTS = [
        'system-administrator' => ['attendance.view_all', 'employee_documents.view_sensitive'],
        'director' => ['attendance.view_all'],
        'manager' => ['attendance.view_all'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('permission_role')) {
            return; // Not installed yet: /install seeds them.
        }

        DB::transaction(fn () => $this->addPermissions());
    }

    private function addPermissions(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            // Permissions that already exist are left alone, and so are their
            // grants: running this again must not undo changes to the roles.
            if (DB::table('permissions')->where('slug', $permission['slug'])->exists()) {
                continue;
            }

            $permissionId = DB::table('permissions')->insertGetId($permission + ['created_at' => now(), 'updated_at' => now()]);
            foreach (self::GRANTS as $role => $slugs) {
                $roleId = DB::table('roles')->where('slug', $role)->value('id');
                if ($roleId && in_array($permission['slug'], $slugs, true)) {
                    $this->grant((int) $roleId, $permissionId);
                }
            }
        }
    }

    private function grant(int $roleId, int $permissionId): void
    {
        $timestamps = Schema::hasColumn('permission_role', 'created_at');
        DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]
            + ($timestamps ? ['created_at' => now(), 'updated_at' => now()] : []));
    }

    /**
     * Rolling back restores a database backup instead.
     */
    public function down(): void {}
};

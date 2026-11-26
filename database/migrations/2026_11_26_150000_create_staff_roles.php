<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The staff roles and their Phase 1 permissions (SECURITY.md item 5, PHASES.md P1-09).
     * Written out here rather than read from the StaffRole enum, so this migration never
     * changes after it has run. Phase 2 adds its permissions in a new migration.
     *
     * @var array<string, list<string>>
     */
    private const ROLES = [
        'admin' => ['manage staff', 'view borrowers', 'view activity log'],
        'loan_officer' => ['view borrowers', 'review kyc'],
        'accounts' => [],
        'viewer' => [],
    ];

    public function up(): void
    {
        $now = now();
        $permissions = array_values(array_unique(array_merge(...array_values(self::ROLES))));

        foreach ($permissions as $permission) {
            DB::table('permissions')->insert(['name' => $permission, 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach (self::ROLES as $role => $rolePermissions) {
            $roleId = DB::table('roles')->insertGetId(['name' => $role, 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);

            foreach ($rolePermissions as $permission) {
                DB::table('role_has_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => DB::table('permissions')->where('name', $permission)->where('guard_name', 'staff')->value('id'),
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->where('guard_name', 'staff')->whereIn('name', array_keys(self::ROLES))->delete();
        DB::table('permissions')->where('guard_name', 'staff')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Admins manage employers and pricing and can suspend accounts (SECURITY.md item 5,
     * SYSTEM_DESIGN.md section 6.1). Written out here so this migration never changes.
     *
     * @var array<string, list<string>>
     */
    private const GRANTS = [
        'manage employers' => ['admin'],
        'manage pricing' => ['admin'],
        'suspend accounts' => ['admin'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::GRANTS as $permission => $roles) {
            $permissionId = DB::table('permissions')->insertGetId(['name' => $permission, 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);

            foreach ($roles as $role) {
                DB::table('role_has_permissions')->insert([
                    'permission_id' => $permissionId,
                    'role_id' => DB::table('roles')->where('name', $role)->where('guard_name', 'staff')->value('id'),
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('permissions')->where('guard_name', 'staff')->whereIn('name', array_keys(self::GRANTS))->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

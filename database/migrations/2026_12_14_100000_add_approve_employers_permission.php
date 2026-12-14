<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * SYSTEM_DESIGN.md section 6.6: the CEO or the COO approve employer applications. No
     * role has it; an admin gives it to a staff member with the "Can approve employers"
     * tick (Innocent, 12 December 2026).
     */
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->insert(['name' => 'approve employers', 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Removing the permission also removes it from every staff member who had it.
     */
    public function down(): void
    {
        DB::table('permissions')->where('guard_name', 'staff')->where('name', 'approve employers')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

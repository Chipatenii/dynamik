<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * PHASES.md P2-14: Admin, Accounts and Viewer see the reports, loan officers do not
     * (Innocent, 25 December 2026). Written out here so this migration never changes.
     */
    public function up(): void
    {
        $now = now();
        $permissionId = DB::table('permissions')->insertGetId(['name' => 'view reports', 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);

        foreach (['admin', 'accounts', 'viewer'] as $role) {
            DB::table('role_has_permissions')->insert([
                'permission_id' => $permissionId,
                'role_id' => DB::table('roles')->where('name', $role)->where('guard_name', 'staff')->value('id'),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // The reports read entries of one type over a period.
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->index(['entry_type', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropIndex(['entry_type', 'effective_date']);
        });

        DB::table('permissions')->where('guard_name', 'staff')->where('name', 'view reports')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

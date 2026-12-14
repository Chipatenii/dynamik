<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SYSTEM_DESIGN.md section 4 (employer_users): which contact a portal user is, HR or
 * payroll. Set for the contacts of a self-registered employer (PHASES.md P1-D5). Users
 * added by staff before, or directly, have none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employer_users', function (Blueprint $table) {
            $table->string('role', 16)->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE employer_users ADD CONSTRAINT employer_users_role_check CHECK (role IS NULL OR role IN ('hr', 'payroll'))");
    }

    public function down(): void
    {
        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE employer_users DROP CONSTRAINT IF EXISTS employer_users_role_check');

        Schema::table('employer_users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};

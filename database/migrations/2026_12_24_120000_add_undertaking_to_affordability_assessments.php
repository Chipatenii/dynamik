<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which wording of the employer undertaking was accepted (PHASES.md P2-X1, SYSTEM_DESIGN.md
 * section 6.2). Who accepted it and when are confirmed_by and confirmed_at, which are saved
 * at the same moment. Empty for advances approved before this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('affordability_assessments', function (Blueprint $table) {
            $table->string('undertaking_version', 32)->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE affordability_assessments ADD CONSTRAINT affordability_undertaking_check CHECK (undertaking_version IS NULL OR (confirmed_by IS NOT NULL AND confirmed_at IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::table('affordability_assessments', function (Blueprint $table) {
            // PostgreSQL drops the check with the column it reads.
            $table->dropColumn('undertaking_version');
        });
    }
};

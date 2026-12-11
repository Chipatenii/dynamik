<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The employer's answers when reviewing each advance (SYSTEM_DESIGN.md section 6.3,
    // client 10 December 2026), kept with the net pay they confirm in the same review. Empty
    // until the employer review (PHASES.md P2-X1) fills them, so the probation and contract
    // rules send the advance to a loan officer until then (Innocent, 11 December 2026).
    public function up(): void
    {
        Schema::table('affordability_assessments', function (Blueprint $table) {
            $table->boolean('past_probation')->nullable()->after('confirmed_at');
            $table->string('employment_type', 16)->nullable()->after('past_probation');
            $table->date('contract_end_date')->nullable()->after('employment_type');
        });

        // Fixed SQL with no input, so no bindings are needed. A fixed-term answer always has
        // its end date, and a permanent one never has one.
        DB::statement("ALTER TABLE affordability_assessments ADD CONSTRAINT affordability_employment_type_check CHECK (employment_type IS NULL OR employment_type IN ('permanent', 'fixed_term'))");
        DB::statement("ALTER TABLE affordability_assessments ADD CONSTRAINT affordability_contract_end_check CHECK ((employment_type = 'fixed_term') = (contract_end_date IS NOT NULL) OR (employment_type IS NULL AND contract_end_date IS NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE affordability_assessments DROP CONSTRAINT affordability_contract_end_check');
        DB::statement('ALTER TABLE affordability_assessments DROP CONSTRAINT affordability_employment_type_check');

        Schema::table('affordability_assessments', function (Blueprint $table) {
            $table->dropColumn(['past_probation', 'employment_type', 'contract_end_date']);
        });
    }
};

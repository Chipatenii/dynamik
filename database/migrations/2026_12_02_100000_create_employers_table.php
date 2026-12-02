<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // MOU partner employers (SYSTEM_DESIGN.md section 4, PHASES.md P1-X1 and P1-C4).
    public function up(): void
    {
        Schema::create('employers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('mou_reference', 64)->unique();
            $table->date('mou_start_date');
            $table->date('mou_end_date')->nullable();
            $table->smallInteger('payday_day');
            $table->string('repayment_method', 32);
            $table->smallInteger('max_tenure_months')->default(1);
            $table->smallInteger('payroll_cutoff_days')->default(7);
            // Section 10, question 4: the exact rule is still open, so it is only recorded for now.
            $table->string('contract_expiry_rule', 32)->default('not_applicable');
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_payday_check CHECK (payday_day BETWEEN 1 AND 31)');
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_repayment_method_check CHECK (repayment_method IN ('payroll_deduction', 'direct_settlement'))");
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_max_tenure_check CHECK (max_tenure_months BETWEEN 1 AND 12)');
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_cutoff_check CHECK (payroll_cutoff_days BETWEEN 1 AND 30)');
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_contract_rule_check CHECK (contract_expiry_rule IN ('not_applicable', 'before_contract_end'))");
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_status_check CHECK (status IN ('active', 'inactive'))");
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_mou_dates_check CHECK (mou_end_date IS NULL OR mou_end_date >= mou_start_date)');
    }

    // Dropping the table also drops its check constraints.
    public function down(): void
    {
        Schema::dropIfExists('employers');
    }
};

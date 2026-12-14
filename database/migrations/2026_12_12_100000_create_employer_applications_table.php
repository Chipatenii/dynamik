<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Employer self-registration (DYN-CR-002, PHASES.md P1-D1 to D5, SYSTEM_DESIGN.md sections
    // 4 and 6.6). One application per applicant account. Answers are empty while it is a
    // draft and are checked as complete when it is submitted.
    public function up(): void
    {
        Schema::create('employer_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            // The applicant is the HR or the payroll contact (Innocent, 12 December 2026).
            $table->string('applicant_role', 16);
            $table->string('status', 24)->default('draft');

            // Company.
            $table->string('legal_name')->nullable();
            $table->string('trading_name')->nullable();
            $table->string('pacra_number', 32)->nullable();
            $table->string('tpin', 32)->nullable();
            $table->string('business_line')->nullable();
            $table->text('physical_address')->nullable();
            $table->string('official_email')->nullable();
            $table->string('website')->nullable();

            // Contacts.
            $table->string('hr_name')->nullable();
            $table->string('hr_job_title')->nullable();
            $table->string('hr_phone', 16)->nullable();
            $table->string('hr_email')->nullable();
            $table->string('payroll_name')->nullable();
            $table->string('payroll_job_title')->nullable();
            $table->string('payroll_phone', 16)->nullable();
            $table->string('payroll_email')->nullable();

            // Workforce and payroll. Only monthly payroll is supported.
            $table->integer('total_employees')->nullable();
            $table->integer('permanent_employees')->nullable();
            $table->integer('fixed_term_employees')->nullable();
            $table->integer('casual_employees')->nullable();
            $table->bigInteger('average_gross_payroll_ngwee')->nullable();
            $table->string('payroll_frequency', 16)->default('monthly');
            $table->smallInteger('pay_day')->nullable();

            // Preferences only: Dynamik sets the final terms on approval.
            $table->string('programme', 24)->nullable();
            $table->bigInteger('preferred_limit_ngwee')->nullable();
            $table->smallInteger('minimum_service_months')->nullable();
            $table->string('repayment_method', 24)->nullable();

            // The review (P1-D4) and the employer it became (P1-D5).
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->date('incorporation_date')->nullable();
            $table->foreignId('employer_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('pacra_number');
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_status_check CHECK (status IN ('draft', 'submitted', 'changes_requested', 'approved', 'rejected'))");
        DB::statement("ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_role_check CHECK (applicant_role IN ('hr', 'payroll'))");
        DB::statement("ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_frequency_check CHECK (payroll_frequency = 'monthly')");
        DB::statement("ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_programme_check CHECK (programme IS NULL OR programme IN ('one_month', 'several_months'))");
        DB::statement("ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_method_check CHECK (repayment_method IS NULL OR repayment_method IN ('payroll_deduction', 'direct_settlement'))");
        DB::statement('ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_pay_day_check CHECK (pay_day IS NULL OR pay_day BETWEEN 1 AND 31)');
        DB::statement('ALTER TABLE employer_applications ADD CONSTRAINT employer_applications_numbers_check CHECK ((total_employees IS NULL OR total_employees >= 0) AND (permanent_employees IS NULL OR permanent_employees >= 0) AND (fixed_term_employees IS NULL OR fixed_term_employees >= 0) AND (casual_employees IS NULL OR casual_employees >= 0) AND (average_gross_payroll_ngwee IS NULL OR average_gross_payroll_ngwee >= 0) AND (preferred_limit_ngwee IS NULL OR preferred_limit_ngwee >= 0) AND (minimum_service_months IS NULL OR minimum_service_months >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_applications');
    }
};

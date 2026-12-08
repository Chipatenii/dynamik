<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One row per advance (SYSTEM_DESIGN.md sections 4 and 6.2), built for PHASES.md P1-C5
    // and P1-C6 with the state machine from P2-08 (Innocent, 8 December 2026). The row
    // describes the agreement; the ledger records what happened to the money.
    public function up(): void
    {
        Schema::create('advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->foreignId('employer_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('employer_review');
            // Shown to the borrower when the advance is declined.
            $table->text('status_reason')->nullable();
            $table->string('repayment_method', 24);
            $table->date('applied_on');
            // Integer ngwee, never a float (CLAUDE.md section 4).
            $table->bigInteger('principal_ngwee');
            // Payroll advances choose whole months; non-payroll advances choose a date.
            $table->smallInteger('tenure_months')->nullable();
            $table->date('repayment_date')->nullable();

            // Pricing and employer terms, copied when the offer is made (CLAUDE.md section 5,
            // rule 7). Never recalculated from today's pricing_plans.
            $table->foreignId('pricing_plan_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('application_fee_bps')->nullable();
            $table->integer('service_fee_monthly_bps')->nullable();
            $table->integer('interest_monthly_bps')->nullable();
            $table->integer('limit_share_bps')->nullable();
            $table->bigInteger('min_amount_ngwee')->nullable();
            $table->smallInteger('payday_day')->nullable();
            $table->smallInteger('payroll_cutoff_days')->nullable();
            $table->smallInteger('max_tenure_months')->nullable();

            // The figures from LoanCalculator: for the offer, then again from the actual
            // payout date when the payout is confirmed (CLAUDE.md section 7, late payout).
            $table->date('payout_date')->nullable();
            $table->bigInteger('application_fee_ngwee')->nullable();
            $table->bigInteger('payout_amount_ngwee')->nullable();
            $table->bigInteger('service_fee_ngwee')->nullable();
            $table->bigInteger('interest_ngwee')->nullable();
            $table->bigInteger('total_repayment_ngwee')->nullable();
            $table->bigInteger('monthly_repayment_ngwee')->nullable();
            $table->date('first_repayment_date')->nullable();
            $table->date('final_repayment_date')->nullable();
            $table->smallInteger('first_period_days')->nullable();

            // The loan officer who approved it in Officer review, who may not also pay it out.
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['borrower_id', 'status']);
            $table->index(['employer_id', 'status']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_status_check CHECK (status IN ('employer_review', 'auto_check', 'officer_review', 'offered', 'accepted', 'withdrawn', 'expired', 'declined', 'paying_out', 'payout_failed', 'active', 'extended', 'overdue', 'repaid'))");
        DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_repayment_method_check CHECK (repayment_method IN ('payroll_deduction', 'direct_settlement'))");
        DB::statement('ALTER TABLE advances ADD CONSTRAINT advances_principal_check CHECK (principal_ngwee > 0)');
        DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_terms_check CHECK ((repayment_method = 'payroll_deduction' AND tenure_months >= 1 AND repayment_date IS NULL) OR (repayment_method = 'direct_settlement' AND repayment_date IS NOT NULL AND tenure_months IS NULL))");

        foreach (['application_fee_ngwee', 'payout_amount_ngwee', 'service_fee_ngwee', 'interest_ngwee', 'total_repayment_ngwee', 'monthly_repayment_ngwee'] as $column) {
            DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_{$column}_check CHECK ({$column} IS NULL OR {$column} >= 0)");
        }

        // SYSTEM_DESIGN.md section 4: the ledger was created in Phase 1 before this table,
        // so its link to advances is added now.
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreign('advance_id')->references('id')->on('advances')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropForeign(['advance_id']);
        });

        Schema::dropIfExists('advances');
    }
};

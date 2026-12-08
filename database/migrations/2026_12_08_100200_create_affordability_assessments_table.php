<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The net pay behind each advance (SYSTEM_DESIGN.md section 4), which the limit rule
    // in RunAdvanceRules reads (section 6.3). Only the figures the rule needs: capturing
    // them in the app comes with P2-02 and P2-X1, which also add the payslip link.
    public function up(): void
    {
        Schema::create('affordability_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->unique()->constrained()->restrictOnDelete();
            $table->bigInteger('declared_net_pay_ngwee');
            // Monthly repayments on loans from other lenders.
            $table->bigInteger('other_loan_repayments_ngwee')->default(0);
            // Confirmed by the employer. The limit rule fails until it is set.
            $table->bigInteger('confirmed_net_pay_ngwee')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE affordability_assessments ADD CONSTRAINT affordability_amounts_check CHECK (declared_net_pay_ngwee >= 0 AND other_loan_repayments_ngwee >= 0 AND (confirmed_net_pay_ngwee IS NULL OR confirmed_net_pay_ngwee >= 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('affordability_assessments');
    }
};

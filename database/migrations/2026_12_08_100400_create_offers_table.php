<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The offer shown to the borrower, with the exact figures from LoanCalculator kept as
    // shown, and how it was accepted (SYSTEM_DESIGN.md sections 4 and 6.4).
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->unique()->constrained()->restrictOnDelete();
            $table->bigInteger('principal_ngwee');
            $table->bigInteger('application_fee_ngwee');
            $table->bigInteger('payout_amount_ngwee');
            $table->bigInteger('service_fee_ngwee');
            $table->bigInteger('interest_ngwee');
            $table->bigInteger('total_repayment_ngwee');
            $table->bigInteger('monthly_repayment_ngwee');
            $table->smallInteger('instalment_count');
            // The figures assume payout on this day. They are final on the actual payout day.
            $table->date('payout_date');
            $table->date('first_repayment_date');
            $table->date('final_repayment_date');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->string('accepted_ip', 45)->nullable();
            $table->string('accepted_user_agent', 255)->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamps();

            $table->index('expires_at');
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_amounts_check CHECK (principal_ngwee > 0 AND application_fee_ngwee >= 0 AND payout_amount_ngwee >= 0 AND service_fee_ngwee >= 0 AND interest_ngwee >= 0 AND total_repayment_ngwee > 0 AND monthly_repayment_ngwee > 0 AND instalment_count >= 1)');
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_one_outcome_check CHECK (num_nonnulls(accepted_at, withdrawn_at, expired_at) <= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};

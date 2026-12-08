<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Repayment schedules and each payroll employer's monthly deduction list
    // (SYSTEM_DESIGN.md sections 4 and 7, PHASES.md P1-C5).
    public function up(): void
    {
        Schema::create('instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->smallInteger('number');
            $table->date('due_date');
            $table->bigInteger('amount_ngwee');
            // Repayments are recorded from P2-10.
            $table->bigInteger('amount_paid_ngwee')->default(0);
            $table->string('status', 16)->default('due');
            $table->timestamps();

            $table->unique(['advance_id', 'number']);
            $table->index('due_date');
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE instalments ADD CONSTRAINT instalments_amounts_check CHECK (number >= 1 AND amount_ngwee > 0 AND amount_paid_ngwee >= 0)');
        DB::statement("ALTER TABLE instalments ADD CONSTRAINT instalments_status_check CHECK (status IN ('due'))");

        Schema::create('deduction_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->restrictOnDelete();
            $table->date('payday');
            $table->string('status', 16)->default('built');
            $table->bigInteger('total_ngwee');
            $table->timestamp('built_at');
            $table->timestamps();

            // Built once per employer and payday, so a rerun never makes a second list.
            $table->unique(['employer_id', 'payday']);
        });

        DB::statement("ALTER TABLE deduction_schedules ADD CONSTRAINT deduction_schedules_status_check CHECK (status IN ('built'))");
        DB::statement('ALTER TABLE deduction_schedules ADD CONSTRAINT deduction_schedules_total_check CHECK (total_ngwee >= 0)');

        Schema::create('deduction_schedule_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deduction_schedule_id')->constrained()->restrictOnDelete();
            // Each instalment is on one list only.
            $table->foreignId('instalment_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_ngwee');
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement('ALTER TABLE deduction_schedule_lines ADD CONSTRAINT deduction_schedule_lines_amount_check CHECK (amount_ngwee > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('deduction_schedule_lines');
        Schema::dropIfExists('deduction_schedules');
        Schema::dropIfExists('instalments');
    }
};

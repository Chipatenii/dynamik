<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What employers say about each payday's deductions, and what they then owe Dynamik
    // (PHASES.md P2-11, P2-E1 and P2-E2, SYSTEM_DESIGN.md sections 4 and 6.7).
    public function up(): void
    {
        Schema::table('deduction_schedules', function (Blueprint $table) {
            // When the employer was emailed that the list is ready, once per list.
            $table->timestamp('sent_at')->nullable();
        });

        Schema::create('deduction_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deduction_schedule_id')->constrained()->restrictOnDelete();
            $table->foreignId('instalment_id')->constrained()->restrictOnDelete();
            $table->boolean('deducted');
            // Why it was not deducted, or why Accounts changed the answer.
            $table->text('reason')->nullable();
            $table->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at');
            // The repayment a deduction paid.
            $table->foreignId('repayment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            // A wrong answer is kept, and a new row holds the right one.
            $table->foreignId('corrected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('corrected_at')->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE deduction_confirmations ADD CONSTRAINT deduction_confirmations_reason_check CHECK (deducted OR reason IS NOT NULL)');
        DB::statement('ALTER TABLE deduction_confirmations ADD CONSTRAINT deduction_confirmations_repayment_check CHECK (deducted OR repayment_id IS NULL)');
        DB::statement('ALTER TABLE deduction_confirmations ADD CONSTRAINT deduction_confirmations_corrected_check CHECK (num_nonnulls(corrected_by, corrected_at) IN (0, 2))');
        // One answer counts per instalment, so a deduction is never counted twice.
        DB::statement('CREATE UNIQUE INDEX deduction_confirmations_one_live ON deduction_confirmations (instalment_id) WHERE corrected_at IS NULL');

        Schema::create('employer_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->restrictOnDelete();
            $table->string('entry_type', 32);
            // Positive adds to what the employer owes.
            $table->bigInteger('amount_ngwee');
            $table->date('payday');
            $table->foreignId('deduction_confirmation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('employer_balance_entries')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['employer_id', 'payday']);
        });

        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_type_check CHECK (entry_type IN ('deduction_confirmed', 'reversal'))");
        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_amount_check CHECK (amount_ngwee <> 0 AND (entry_type <> 'deduction_confirmed' OR (amount_ngwee > 0 AND deduction_confirmation_id IS NOT NULL)))");
        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_reversal_check CHECK ((entry_type = 'reversal') = (reverses_entry_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX employer_balance_entries_one_deduction ON employer_balance_entries (deduction_confirmation_id) WHERE entry_type = 'deduction_confirmed'");

        // Append-only in the database itself, like the ledger.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION employer_balance_entries_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'employer_balance_entries is append-only. Write a reversal entry instead.';
            END;
            $$;

            CREATE TRIGGER employer_balance_entries_no_update_or_delete
                BEFORE UPDATE OR DELETE ON employer_balance_entries
                FOR EACH ROW EXECUTE FUNCTION employer_balance_entries_append_only();

            CREATE TRIGGER employer_balance_entries_no_truncate
                BEFORE TRUNCATE ON employer_balance_entries
                FOR EACH STATEMENT EXECUTE FUNCTION employer_balance_entries_append_only();
            SQL);

        DB::statement('ALTER TABLE repayments DROP CONSTRAINT repayments_channel_check');
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_channel_check CHECK (channel IN ('mobile_money', 'bank_transfer', 'employer_deduction'))");
    }

    // Removes what employers answered and owe. Fails, on purpose, once a deduction is recorded
    // as a repayment, as that would lose money records.
    public function down(): void
    {
        DB::statement('ALTER TABLE repayments DROP CONSTRAINT repayments_channel_check');
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_channel_check CHECK (channel IN ('mobile_money', 'bank_transfer'))");

        Schema::dropIfExists('employer_balance_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS employer_balance_entries_append_only()');
        Schema::dropIfExists('deduction_confirmations');
        Schema::table('deduction_schedules', function (Blueprint $table) {
            $table->dropColumn('sent_at');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What employers pay Dynamik, the alerts when they do not, and the hold (PHASES.md P2-E3
    // to P2-E5, SYSTEM_DESIGN.md sections 4 and 6.7).
    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->unsignedSmallInteger('remittance_due_days')->default(3);
            $table->unsignedSmallInteger('hold_after_days')->default(10);
            $table->text('hold_reason')->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE employers DROP CONSTRAINT employers_status_check');
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_status_check CHECK (status IN ('active', 'on_hold', 'inactive'))");
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_hold_reason_check CHECK ((status = 'on_hold') = (hold_reason IS NOT NULL))");
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_remittance_days_check CHECK (remittance_due_days >= 1 AND hold_after_days > remittance_due_days)');

        // One list per employer and payday, so each alert and the hold happen once for it.
        Schema::table('deduction_schedules', function (Blueprint $table) {
            $table->timestamp('first_alert_at')->nullable();
            $table->timestamp('final_alert_at')->nullable();
            $table->timestamp('held_at')->nullable();
        });

        Schema::create('employer_remittances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->constrained()->restrictOnDelete();
            $table->date('payday');
            // The proof of payment, on the private disk. Accounts can record money without one.
            $table->string('proof_path')->nullable();
            $table->string('proof_mime_type', 64)->nullable();
            $table->unsignedInteger('proof_size_bytes')->nullable();
            $table->char('proof_sha256', 64)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('uploaded_at')->nullable();
            // Empty until Accounts record the money.
            $table->bigInteger('amount_ngwee')->nullable();
            $table->string('reference', 64)->nullable();
            $table->date('received_on')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->index(['employer_id', 'payday']);
        });

        DB::statement('ALTER TABLE employer_remittances ADD CONSTRAINT employer_remittances_proof_check CHECK (num_nonnulls(proof_path, proof_mime_type, proof_size_bytes, proof_sha256, uploaded_by, uploaded_at) IN (0, 6))');
        DB::statement('ALTER TABLE employer_remittances ADD CONSTRAINT employer_remittances_recorded_check CHECK (num_nonnulls(amount_ngwee, reference, received_on, recorded_by, recorded_at) IN (0, 5) AND amount_ngwee > 0)');
        DB::statement('ALTER TABLE employer_remittances ADD CONSTRAINT employer_remittances_reversed_check CHECK (num_nonnulls(reversed_by, reversed_at, reversal_reason) IN (0, 3) AND (reversed_at IS NULL OR recorded_at IS NOT NULL))');
        DB::statement('ALTER TABLE employer_remittances ADD CONSTRAINT employer_remittances_empty_check CHECK (proof_path IS NOT NULL OR recorded_at IS NOT NULL)');
        // One proof at a time waits for Accounts.
        DB::statement('CREATE UNIQUE INDEX employer_remittances_one_waiting ON employer_remittances (employer_id, payday) WHERE recorded_at IS NULL');
        // The same payment is never recorded twice for a payday. One payment may cover two paydays.
        DB::statement('CREATE UNIQUE INDEX employer_remittances_one_reference ON employer_remittances (employer_id, payday, reference) WHERE recorded_at IS NOT NULL AND reversed_at IS NULL');

        Schema::table('employer_balance_entries', function (Blueprint $table) {
            $table->foreignId('employer_remittance_id')->nullable()->constrained()->restrictOnDelete();
        });

        DB::statement('ALTER TABLE employer_balance_entries DROP CONSTRAINT employer_balance_entries_type_check');
        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_type_check CHECK (entry_type IN ('deduction_confirmed', 'remittance_received', 'reversal'))");
        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_remittance_check CHECK (entry_type <> 'remittance_received' OR (amount_ngwee < 0 AND employer_remittance_id IS NOT NULL))");
        DB::statement('ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_source_check CHECK (num_nonnulls(deduction_confirmation_id, employer_remittance_id) = 1)');
        DB::statement("CREATE UNIQUE INDEX employer_balance_entries_one_remittance ON employer_balance_entries (employer_remittance_id) WHERE entry_type = 'remittance_received'");
    }

    // Fails, on purpose, once a payment is recorded or an employer is on hold, as going back
    // would lose money records or lift the hold.
    public function down(): void
    {
        DB::statement('ALTER TABLE employers DROP CONSTRAINT employers_status_check');
        DB::statement("ALTER TABLE employers ADD CONSTRAINT employers_status_check CHECK (status IN ('active', 'inactive'))");

        DB::statement('ALTER TABLE employer_balance_entries DROP CONSTRAINT employer_balance_entries_type_check');
        DB::statement("ALTER TABLE employer_balance_entries ADD CONSTRAINT employer_balance_entries_type_check CHECK (entry_type IN ('deduction_confirmed', 'reversal'))");
        DB::statement('ALTER TABLE employer_balance_entries DROP CONSTRAINT employer_balance_entries_remittance_check');
        DB::statement('ALTER TABLE employer_balance_entries DROP CONSTRAINT employer_balance_entries_source_check');
        DB::statement('DROP INDEX employer_balance_entries_one_remittance');
        Schema::table('employer_balance_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employer_remittance_id');
        });

        Schema::dropIfExists('employer_remittances');
        Schema::table('deduction_schedules', function (Blueprint $table) {
            $table->dropColumn(['first_alert_at', 'final_alert_at', 'held_at']);
        });

        DB::statement('ALTER TABLE employers DROP CONSTRAINT employers_hold_reason_check');
        DB::statement('ALTER TABLE employers DROP CONSTRAINT employers_remittance_days_check');
        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn(['remittance_due_days', 'hold_after_days', 'hold_reason']);
        });
    }
};

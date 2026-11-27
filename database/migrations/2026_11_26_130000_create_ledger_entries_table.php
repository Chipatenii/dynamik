<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The append-only money ledger (SYSTEM_DESIGN.md section 4, PHASES.md P1-10). Phase 1
    // creates the table and its protections only. No code writes to it until Phase 2.
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            // The advances table arrives in Phase 2 (P2-08), which adds the foreign key.
            $table->unsignedBigInteger('advance_id')->index();
            $table->string('entry_type', 32);
            // Integer ngwee, never a float (CLAUDE.md section 4).
            $table->bigInteger('amount_ngwee');
            $table->date('effective_date');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // A correction points at the entry it reverses. Each entry is reversed at most once.
            $table->foreignId('reverses_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            // Entries are never updated, so there is no updated_at.
            $table->timestamp('created_at')->useCurrent();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_entry_type_check CHECK (entry_type IN ('principal_disbursed', 'fee_charged', 'interest_accrued', 'penalty_charged', 'repayment_received', 'waiver', 'reversal'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_check CHECK (amount_ngwee <> 0)');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_reversal_check CHECK ((entry_type = 'reversal') = (reverses_entry_id IS NOT NULL))");

        // CLAUDE.md section 5, rule 1: the database itself refuses UPDATE, DELETE and
        // TRUNCATE, whatever the app or a person at a SQL prompt tries. OR REPLACE, because
        // wiping a database drops its tables but not its functions.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_entries_append_only() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'ledger_entries is append-only. Write a reversal entry instead.';
            END;
            $$;

            CREATE TRIGGER ledger_entries_no_update_or_delete
                BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_entries_append_only();

            CREATE TRIGGER ledger_entries_no_truncate
                BEFORE TRUNCATE ON ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION ledger_entries_append_only();
            SQL);
    }

    // Destructive by design: rolling back removes the ledger. Never run it once Phase 2
    // has written money entries.
    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS ledger_entries_append_only()');
    }
};

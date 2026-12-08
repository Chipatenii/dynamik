<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // The entry types in SYSTEM_DESIGN.md section 4, from the loan rules confirmed on
    // 27 November 2026. The Phase 1 table allowed the earlier daily-interest types, and no
    // entry had been written with them (Innocent, 8 December 2026). Fixed SQL, no input.
    public function up(): void
    {
        DB::statement('ALTER TABLE ledger_entries DROP CONSTRAINT ledger_entries_entry_type_check');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_entry_type_check CHECK (entry_type IN ('principal_disbursed', 'application_fee_charged', 'service_fee_charged', 'interest_charged', 'penalty_charged', 'repayment_received', 'settlement_adjustment', 'waiver', 'reversal'))");
    }

    // Fails if entries of the new types exist, as the ledger can never be edited to fit.
    public function down(): void
    {
        DB::statement('ALTER TABLE ledger_entries DROP CONSTRAINT ledger_entries_entry_type_check');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_entry_type_check CHECK (entry_type IN ('principal_disbursed', 'fee_charged', 'interest_accrued', 'penalty_charged', 'repayment_received', 'waiver', 'reversal'))");
    }
};

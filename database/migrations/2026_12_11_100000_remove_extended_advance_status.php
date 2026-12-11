<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // There are no extensions (client, 10 and 11 December 2026, SYSTEM_DESIGN.md section 6.2),
    // so an advance can no longer be extended. No code ever moved an advance there, so no row
    // holds it; if one did, adding the check would fail rather than lose it. Fixed SQL, no input.
    public function up(): void
    {
        DB::statement('ALTER TABLE advances DROP CONSTRAINT advances_status_check');
        DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_status_check CHECK (status IN ('employer_review', 'auto_check', 'officer_review', 'offered', 'accepted', 'withdrawn', 'expired', 'declined', 'paying_out', 'payout_failed', 'active', 'overdue', 'repaid'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE advances DROP CONSTRAINT advances_status_check');
        DB::statement("ALTER TABLE advances ADD CONSTRAINT advances_status_check CHECK (status IN ('employer_review', 'auto_check', 'officer_review', 'offered', 'accepted', 'withdrawn', 'expired', 'declined', 'paying_out', 'payout_failed', 'active', 'extended', 'overdue', 'repaid'))");
    }
};

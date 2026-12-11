<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every payout carries the advance's one fixed reference, retries included
    // (SYSTEM_DESIGN.md section 6.5), so the reference lives on the advance and is no longer
    // unique per payout attempt. One payout at a time per advance is still enforced by the
    // payouts_one_live_unique index.
    public function up(): void
    {
        Schema::table('advances', function (Blueprint $table) {
            $table->string('payout_reference', 64)->nullable()->unique()->after('max_tenure_months');
        });

        Schema::table('payouts', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->index('idempotency_key');
        });
    }

    // Fails once a retry has reused a reference, as the old rule allowed only one per attempt.
    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropIndex(['idempotency_key']);
            $table->unique('idempotency_key');
        });

        Schema::table('advances', function (Blueprint $table) {
            $table->dropUnique(['payout_reference']);
            $table->dropColumn('payout_reference');
        });
    }
};

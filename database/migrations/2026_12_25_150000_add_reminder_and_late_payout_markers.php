<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // So a rerun never sends the same reminder or alert twice (PHASES.md P2-13,
    // SYSTEM_DESIGN.md section 7).
    public function up(): void
    {
        Schema::table('instalments', function (Blueprint $table) {
            // The Lusaka date of the last reminder. At most one goes out a day.
            $table->date('last_reminded_on')->nullable();
            $table->index(['status', 'due_date']);
        });

        Schema::table('payouts', function (Blueprint $table) {
            $table->timestamp('late_alert_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payouts', function (Blueprint $table) {
            $table->dropColumn('late_alert_at');
        });

        Schema::table('instalments', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_date']);
            $table->dropColumn('last_reminded_on');
        });
    }
};

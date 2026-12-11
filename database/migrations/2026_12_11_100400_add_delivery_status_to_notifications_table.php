<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // What the SMS provider says became of each message, fetched by CheckSmsDelivery as
    // ExciteSMS has no delivery callbacks (SYSTEM_DESIGN.md sections 4 and 7, PHASES.md P1-11).
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            // The provider's own word, such as Delivered, kept as given.
            $table->string('provider_status', 32)->nullable()->after('provider_reference');
            $table->timestamp('status_checked_at')->nullable()->after('provider_status');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn(['provider_status', 'status_checked_at']);
        });
    }
};

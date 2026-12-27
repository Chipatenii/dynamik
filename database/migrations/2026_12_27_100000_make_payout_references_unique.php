<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // One transfer pays one advance, so its reference is recorded once (SYSTEM_DESIGN.md
    // section 6.5). Stops with an error, changing nothing, if a reference is already repeated.
    public function up(): void
    {
        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("CREATE UNIQUE INDEX payouts_reference_unique ON payouts (channel, provider_reference) WHERE status = 'confirmed'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX payouts_reference_unique');
    }
};

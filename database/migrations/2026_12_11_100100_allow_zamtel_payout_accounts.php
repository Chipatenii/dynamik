<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Payout numbers may be MTN, Airtel or Zamtel (SYSTEM_DESIGN.md section 4), as Lenco pays
    // to all three. Fixed SQL, no input.
    public function up(): void
    {
        DB::statement('ALTER TABLE payout_accounts DROP CONSTRAINT payout_accounts_provider_check');
        DB::statement("ALTER TABLE payout_accounts ADD CONSTRAINT payout_accounts_provider_check CHECK (provider IN ('mtn', 'airtel', 'zamtel'))");
    }

    // Fails while a Zamtel number is stored, as rolling back would otherwise drop it.
    public function down(): void
    {
        DB::statement('ALTER TABLE payout_accounts DROP CONSTRAINT payout_accounts_provider_check');
        DB::statement("ALTER TABLE payout_accounts ADD CONSTRAINT payout_accounts_provider_check CHECK (provider IN ('mtn', 'airtel'))");
    }
};

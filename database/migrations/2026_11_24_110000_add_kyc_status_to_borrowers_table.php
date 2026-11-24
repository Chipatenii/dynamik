<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // KYC status on the borrower (SYSTEM_DESIGN.md section 4), with the four states
    // confirmed for P1-06.
    public function up(): void
    {
        Schema::table('borrowers', function (Blueprint $table) {
            $table->string('kyc_status', 16)->default('not_submitted');
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_kyc_status_check CHECK (kyc_status IN ('not_submitted', 'submitted', 'approved', 'rejected'))");
    }

    // Dropping the column also drops its check constraint.
    public function down(): void
    {
        Schema::table('borrowers', function (Blueprint $table) {
            $table->dropColumn('kyc_status');
        });
    }
};

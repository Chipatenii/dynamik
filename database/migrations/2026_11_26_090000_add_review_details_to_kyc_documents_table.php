<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // KYC review (PHASES.md P1-08). Innocent confirmed on 26 November 2026 that a loan
    // officer gives a reason for every file they do not accept, and the borrower sees it.
    public function up(): void
    {
        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_rejection_reason_check CHECK (review_status <> 'rejected' OR rejection_reason IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE kyc_documents DROP CONSTRAINT kyc_documents_rejection_reason_check');

        Schema::table('kyc_documents', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'reviewed_at']);
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Uploaded identity files (SYSTEM_DESIGN.md section 4). The file sits on the private
     * disk under a random name. Its own name is never kept (CLAUDE.md section 6, rule 14).
     */
    public function up(): void
    {
        Schema::create('kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->string('path')->unique();
            $table->string('mime_type', 64);
            $table->bigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('review_status', 16)->default('pending');
            // Filled in by staff review in P1-08.
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['borrower_id', 'type']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_type_check CHECK (type IN ('nrc', 'payslip', 'bank_statement', 'proof_of_residence'))");
        DB::statement("ALTER TABLE kyc_documents ADD CONSTRAINT kyc_documents_review_status_check CHECK (review_status IN ('pending', 'accepted', 'rejected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_documents');
    }
};

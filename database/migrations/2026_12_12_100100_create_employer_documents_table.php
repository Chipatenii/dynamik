<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Company documents (KYB) for an employer application (SYSTEM_DESIGN.md sections 4 and
    // 6.6, PHASES.md P1-D3). Stored like borrower KYC: private disk, random names.
    public function up(): void
    {
        Schema::create('employer_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_application_id')->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->string('path');
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('review_status', 16)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            // The same file is never kept twice on one application.
            $table->unique(['employer_application_id', 'sha256']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE employer_documents ADD CONSTRAINT employer_documents_type_check CHECK (type IN ('certificate_of_incorporation', 'tax_certificate', 'bank_statement', 'sample_payroll', 'company_profile'))");
        DB::statement("ALTER TABLE employer_documents ADD CONSTRAINT employer_documents_review_check CHECK (review_status IN ('pending', 'accepted', 'rejected'))");
        DB::statement("ALTER TABLE employer_documents ADD CONSTRAINT employer_documents_reason_check CHECK ((review_status = 'rejected') = (rejection_reason IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('employer_documents');
    }
};

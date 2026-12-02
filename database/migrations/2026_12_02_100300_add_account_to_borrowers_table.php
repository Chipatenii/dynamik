<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The borrower account lifecycle (SYSTEM_DESIGN.md sections 4 and 6.1, PHASES.md
    // P1-C1): the employer confirms the employee, then Dynamik confirms the account.
    public function up(): void
    {
        Schema::table('borrowers', function (Blueprint $table) {
            // Required at registration. Empty only for accounts created before P1-C1.
            $table->foreignId('employer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('employee_number', 50)->nullable();
            $table->string('account_status', 20)->default('pending_employer');
            // Shown to the borrower when the account is rejected or suspended.
            $table->string('account_status_reason', 500)->nullable();
            $table->foreignId('employer_confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('employer_confirmed_at')->nullable();
            $table->foreignId('lender_confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('lender_confirmed_at')->nullable();

            // One account per employee number at each employer.
            $table->unique(['employer_id', 'employee_number']);
            $table->index('account_status');
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_status_check CHECK (account_status IN ('pending_employer', 'pending_lender', 'active', 'rejected', 'suspended'))");
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_reason_check CHECK (account_status NOT IN ('rejected', 'suspended') OR account_status_reason IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT IF EXISTS borrowers_account_reason_check');
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT IF EXISTS borrowers_account_status_check');

        Schema::table('borrowers', function (Blueprint $table) {
            $table->dropUnique(['employer_id', 'employee_number']);
            $table->dropIndex(['account_status']);
            $table->dropConstrainedForeignId('employer_id');
            $table->dropConstrainedForeignId('employer_confirmed_by');
            $table->dropConstrainedForeignId('lender_confirmed_by');
            $table->dropColumn(['employee_number', 'account_status', 'account_status_reason', 'employer_confirmed_at', 'lender_confirmed_at']);
        });
    }
};

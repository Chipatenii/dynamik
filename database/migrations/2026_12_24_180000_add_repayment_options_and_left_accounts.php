<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Interest-only payments, early part repayments and borrowers who left their employer
    // (PHASES.md P2-X2 and P2-17, SYSTEM_DESIGN.md sections 4, 5.9, 5.10 and 6.1).
    public function up(): void
    {
        Schema::table('repayments', function (Blueprint $table) {
            $table->string('kind', 24)->default('standard');
            // The new application fee an interest-only payment pays.
            $table->bigInteger('fee_ngwee')->default(0);
            $table->foreignId('fee_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignId('service_fee_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignId('interest_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            // What later charges run on: the amount still borrowed, from when, over how many repayments.
            $table->date('terms_start_on')->nullable();
            $table->bigInteger('terms_principal_ngwee')->nullable();
            $table->unsignedSmallInteger('terms_instalments')->nullable();
            // The advance's figures and open instalments before this payment, to put back if it is reversed.
            $table->jsonb('previous_terms')->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_kind_check CHECK (kind IN ('standard', 'interest_only', 'part_direct', 'keep_tenure', 'shorten_tenure'))");
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_terms_check CHECK (num_nonnulls(terms_start_on, terms_principal_ngwee, terms_instalments, previous_terms) = CASE WHEN kind = 'standard' THEN 0 ELSE 4 END)");
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_fee_check CHECK (fee_ngwee = 0 OR (fee_ngwee > 0 AND kind = 'interest_only' AND fee_entry_id IS NOT NULL))");
        DB::statement('ALTER TABLE repayments DROP CONSTRAINT repayments_amounts_check');
        DB::statement('ALTER TABLE repayments ADD CONSTRAINT repayments_amounts_check CHECK (amount_ngwee > 0 AND charges_ngwee >= 0 AND penalties_ngwee >= 0 AND principal_ngwee >= 0 AND charges_ngwee + penalties_ngwee + principal_ngwee + fee_ngwee = amount_ngwee)');

        Schema::create('repayment_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->string('type', 24);
            $table->string('tenure_choice', 24)->nullable();
            // The amount shown to the borrower on the day they asked.
            $table->bigInteger('amount_ngwee');
            $table->string('status', 16)->default('open');
            $table->foreignId('repayment_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE repayment_requests ADD CONSTRAINT repayment_requests_type_check CHECK (type IN ('full', 'part', 'interest_only'))");
        DB::statement("ALTER TABLE repayment_requests ADD CONSTRAINT repayment_requests_tenure_check CHECK (tenure_choice IS NULL OR (type = 'part' AND tenure_choice IN ('keep_tenure', 'shorten_tenure')))");
        DB::statement("ALTER TABLE repayment_requests ADD CONSTRAINT repayment_requests_status_check CHECK (status IN ('open', 'replaced', 'recorded') AND (status = 'recorded') = (repayment_id IS NOT NULL))");
        DB::statement('ALTER TABLE repayment_requests ADD CONSTRAINT repayment_requests_amount_check CHECK (amount_ngwee > 0)');
        DB::statement("CREATE UNIQUE INDEX repayment_requests_one_open ON repayment_requests (advance_id) WHERE status = 'open'");

        Schema::table('borrowers', function (Blueprint $table) {
            // When the account was suspended or marked as left. A payout sent on or before that
            // day can still be recorded.
            $table->date('borrowing_stopped_on')->nullable();
        });
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT borrowers_account_status_check');
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT borrowers_account_reason_check');
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_status_check CHECK (account_status IN ('pending_employer', 'pending_lender', 'active', 'rejected', 'suspended', 'left'))");
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_reason_check CHECK (account_status NOT IN ('rejected', 'suspended', 'left') OR account_status_reason IS NOT NULL)");
    }

    // Fails, on purpose, once an interest-only payment, a repayment that lowered the charges or a borrower
    // who left is recorded, as removing them would lose money records.
    public function down(): void
    {
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT borrowers_account_status_check');
        DB::statement('ALTER TABLE borrowers DROP CONSTRAINT borrowers_account_reason_check');
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_status_check CHECK (account_status IN ('pending_employer', 'pending_lender', 'active', 'rejected', 'suspended'))");
        DB::statement("ALTER TABLE borrowers ADD CONSTRAINT borrowers_account_reason_check CHECK (account_status NOT IN ('rejected', 'suspended') OR account_status_reason IS NOT NULL)");
        Schema::table('borrowers', function (Blueprint $table) {
            $table->dropColumn('borrowing_stopped_on');
        });

        Schema::dropIfExists('repayment_requests');

        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_only_standard CHECK (kind = 'standard')");
        DB::statement('ALTER TABLE repayments DROP CONSTRAINT repayments_only_standard');
        foreach (['kind', 'terms', 'fee', 'amounts'] as $check) {
            DB::statement("ALTER TABLE repayments DROP CONSTRAINT repayments_{$check}_check");
        }
        Schema::table('repayments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fee_entry_id');
            $table->dropConstrainedForeignId('service_fee_entry_id');
            $table->dropConstrainedForeignId('interest_entry_id');
            $table->dropColumn(['kind', 'fee_ngwee', 'terms_start_on', 'terms_principal_ngwee', 'terms_instalments', 'previous_terms']);
        });
        DB::statement('ALTER TABLE repayments ADD CONSTRAINT repayments_amounts_check CHECK (amount_ngwee > 0 AND charges_ngwee >= 0 AND penalties_ngwee >= 0 AND principal_ngwee >= 0 AND charges_ngwee + penalties_ngwee + principal_ngwee = amount_ngwee)');
    }
};

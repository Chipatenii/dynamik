<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Where advances are paid and each payout attempt (SYSTEM_DESIGN.md sections 4 and 6.5).
    public function up(): void
    {
        Schema::create('payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->string('provider', 16);
            // Encrypted by the model (CLAUDE.md section 6, rule 12).
            $table->text('number');
            // Until ZynlePay is live, Accounts look up the registered name and type it in,
            // and the system compares it with the borrower's name (Innocent, 8 December 2026).
            $table->string('registered_name')->nullable();
            $table->boolean('name_matches')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
            // Set when the borrower adds a new number. Old numbers are kept for audit.
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE payout_accounts ADD CONSTRAINT payout_accounts_provider_check CHECK (provider IN ('mtn', 'airtel'))");
        DB::statement('CREATE UNIQUE INDEX payout_accounts_one_current_unique ON payout_accounts (borrower_id) WHERE replaced_at IS NULL');

        Schema::create('payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('payout_account_id')->constrained()->restrictOnDelete();
            $table->smallInteger('attempt');
            // "Get paid" is idempotent: one key per attempt (SYSTEM_DESIGN.md section 6.4).
            $table->string('idempotency_key', 64)->unique();
            $table->string('channel', 16);
            $table->bigInteger('amount_ngwee');
            $table->string('status', 16)->default('requested');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            // The reference from the mobile money provider, typed in by Accounts.
            $table->string('provider_reference', 64)->nullable();
            $table->date('paid_on')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('failed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('failed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['advance_id', 'attempt']);
        });

        DB::statement("ALTER TABLE payouts ADD CONSTRAINT payouts_status_check CHECK (status IN ('requested', 'confirmed', 'failed'))");
        DB::statement("ALTER TABLE payouts ADD CONSTRAINT payouts_channel_check CHECK (channel IN ('manual'))");
        DB::statement('ALTER TABLE payouts ADD CONSTRAINT payouts_amount_check CHECK (amount_ngwee > 0)');
        // One payout in progress or done per advance, so a double tap never pays twice.
        DB::statement("CREATE UNIQUE INDEX payouts_one_live_unique ON payouts (advance_id) WHERE status <> 'failed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('payout_accounts');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    // Money received and automatic penalties (PHASES.md P2-10, SYSTEM_DESIGN.md sections 4,
    // 5.6, 5.8 and 5.11).
    public function up(): void
    {
        Schema::create('repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->bigInteger('amount_ngwee');
            $table->string('channel', 24);
            $table->string('external_reference', 64);
            $table->date('received_on');
            // What the payment cleared, in the order in section 5.11.
            $table->bigInteger('charges_ngwee');
            $table->bigInteger('penalties_ngwee');
            $table->bigInteger('principal_ngwee');
            $table->foreignId('ledger_entry_id')->unique()->constrained()->restrictOnDelete();
            // The charges taken off when this payment settled the advance early.
            $table->foreignId('adjustment_entry_id')->nullable()->unique()->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
            $table->timestamps();

            $table->index(['advance_id', 'id']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE repayments ADD CONSTRAINT repayments_channel_check CHECK (channel IN ('mobile_money', 'bank_transfer'))");
        DB::statement('ALTER TABLE repayments ADD CONSTRAINT repayments_amounts_check CHECK (amount_ngwee > 0 AND charges_ngwee >= 0 AND penalties_ngwee >= 0 AND principal_ngwee >= 0 AND charges_ngwee + penalties_ngwee + principal_ngwee = amount_ngwee)');
        DB::statement('ALTER TABLE repayments ADD CONSTRAINT repayments_reversal_check CHECK (num_nonnulls(reversed_by, reversed_at, reversal_reason) IN (0, 3))');
        // The same payment is never recorded twice, unless the first record was reversed.
        DB::statement('CREATE UNIQUE INDEX repayments_reference_unique ON repayments (channel, external_reference) WHERE reversed_at IS NULL');

        DB::statement('ALTER TABLE instalments DROP CONSTRAINT instalments_status_check');
        DB::statement("ALTER TABLE instalments ADD CONSTRAINT instalments_status_check CHECK (status IN ('due', 'paid', 'settled'))");
        DB::statement('ALTER TABLE instalments ADD CONSTRAINT instalments_paid_check CHECK (amount_paid_ngwee <= amount_ngwee)');

        // The nightly job has no user, so only automatic penalties may have none. The key
        // stops a rerun charging the same day twice.
        DB::statement('ALTER TABLE ledger_entries ALTER COLUMN created_by DROP NOT NULL');
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_created_by_check CHECK (created_by IS NOT NULL OR entry_type = 'penalty_charged')");
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->string('idempotency_key', 64)->nullable()->unique();
        });
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_penalty_key_check CHECK (entry_type <> 'penalty_charged' OR idempotency_key IS NOT NULL)");

        // Accounts record repayments (SECURITY.md item 5).
        $now = now();
        $permission = DB::table('permissions')->insertGetId(['name' => 'record repayments', 'guard_name' => 'staff', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('role_has_permissions')->insert([
            'permission_id' => $permission,
            'role_id' => DB::table('roles')->where('name', 'accounts')->where('guard_name', 'staff')->value('id'),
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // Removes the repayment records. Fails, on purpose, once an automatic penalty or a paid
    // instalment exists, as the ledger can never be edited to fit.
    public function down(): void
    {
        DB::table('permissions')->where('guard_name', 'staff')->where('name', 'record repayments')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::statement('ALTER TABLE ledger_entries DROP CONSTRAINT ledger_entries_penalty_key_check');
        DB::statement('ALTER TABLE ledger_entries DROP CONSTRAINT ledger_entries_created_by_check');
        DB::statement('ALTER TABLE ledger_entries ALTER COLUMN created_by SET NOT NULL');
        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->dropColumn('idempotency_key');
        });

        DB::statement('ALTER TABLE instalments DROP CONSTRAINT instalments_paid_check');
        DB::statement('ALTER TABLE instalments DROP CONSTRAINT instalments_status_check');
        DB::statement("ALTER TABLE instalments ADD CONSTRAINT instalments_status_check CHECK (status IN ('due'))");

        Schema::dropIfExists('repayments');
    }
};

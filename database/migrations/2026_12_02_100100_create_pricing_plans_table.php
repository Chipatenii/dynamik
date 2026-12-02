<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Rates, default or per employer, versioned by effective date (SYSTEM_DESIGN.md
    // sections 4 and 5.1, PHASES.md P1-X3). Rates are monthly basis points.
    public function up(): void
    {
        Schema::create('pricing_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employer_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('application_fee_bps');
            $table->integer('service_fee_monthly_bps');
            $table->integer('interest_monthly_bps');
            $table->integer('limit_share_bps');
            $table->bigInteger('min_amount_ngwee');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['employer_id', 'effective_from']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        foreach (['application_fee_bps', 'service_fee_monthly_bps', 'interest_monthly_bps', 'limit_share_bps'] as $column) {
            DB::statement("ALTER TABLE pricing_plans ADD CONSTRAINT pricing_plans_{$column}_check CHECK ({$column} BETWEEN 0 AND 10000)");
        }

        DB::statement('ALTER TABLE pricing_plans ADD CONSTRAINT pricing_plans_min_amount_check CHECK (min_amount_ngwee >= 0)');
        DB::statement('ALTER TABLE pricing_plans ADD CONSTRAINT pricing_plans_dates_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        // The unique index above treats empty employer IDs as different, so the default plan needs its own.
        DB::statement('CREATE UNIQUE INDEX pricing_plans_default_effective_from_unique ON pricing_plans (effective_from) WHERE employer_id IS NULL');

        // The default pricing the client confirmed on 27 November 2026 (CLAUDE.md section 7).
        DB::table('pricing_plans')->insert([
            'employer_id' => null,
            'application_fee_bps' => 500,
            'service_fee_monthly_bps' => 1100,
            'interest_monthly_bps' => 400,
            'limit_share_bps' => 4000,
            'min_amount_ngwee' => 50000,
            'effective_from' => '2026-11-27',
            'effective_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_plans');
    }
};

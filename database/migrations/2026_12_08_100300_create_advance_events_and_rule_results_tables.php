<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Every status change and every automatic rule result, kept for audit
    // (SYSTEM_DESIGN.md sections 4, 6.3 and 6.4). Both are only ever added to.
    public function up(): void
    {
        Schema::create('advance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            // Empty when the system moved it, such as an offer expiring.
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['advance_id', 'id']);
        });

        Schema::create('advance_rule_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advance_id')->constrained()->restrictOnDelete();
            $table->string('rule', 24);
            $table->boolean('passed');
            // The values the rule compared, so a reviewer can see why it passed or failed.
            $table->jsonb('checked');
            $table->timestamp('run_at');

            $table->index(['advance_id', 'run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advance_rule_results');
        Schema::dropIfExists('advance_events');
    }
};

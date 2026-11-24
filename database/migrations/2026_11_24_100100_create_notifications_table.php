<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every SMS and email sent (SYSTEM_DESIGN.md section 4). It records who a message
     * went to and whether it was sent, never the message text, so OTP codes are not
     * stored here (CLAUDE.md section 6, rule 13).
     */
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16);
            $table->string('template', 64);
            $table->string('recipient');
            $table->string('status', 16);
            $table->string('provider_reference')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};

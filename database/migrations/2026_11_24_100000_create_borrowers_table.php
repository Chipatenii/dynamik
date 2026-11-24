<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Borrower profile (SYSTEM_DESIGN.md section 4). The employer and employee number
     * columns wait for the employer item (PHASES.md P1-X1, locked), and KYC status
     * for P1-06.
     */
    public function up(): void
    {
        Schema::create('borrowers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            // Encrypted with the app key (CLAUDE.md section 6, rule 12). Never searched directly.
            $table->text('nrc');
            // Keyed hash of the NRC, so duplicate checks never decrypt anything.
            $table->string('nrc_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('borrowers');
    }
};

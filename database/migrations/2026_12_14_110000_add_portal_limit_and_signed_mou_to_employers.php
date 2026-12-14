<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SYSTEM_DESIGN.md section 4 (employers) and section 6.6, PHASES.md P1-D5.
 *
 * max_portal_users: 2 by default, an admin may set 2 to 10 (Innocent, 14 Dec 2026). Every
 * employer that exists keeps 2, the fixed limit until now.
 *
 * The signed MOU file: required when an employer is set up from an application, optional
 * for employers added directly (Innocent, 14 Dec 2026). Stored on the private disk like
 * KYC documents. Its columns are all empty or all filled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->smallInteger('max_portal_users')->default(2);
            $table->string('signed_mou_path')->nullable();
            $table->string('signed_mou_mime_type', 64)->nullable();
            $table->unsignedInteger('signed_mou_size_bytes')->nullable();
            $table->char('signed_mou_sha256', 64)->nullable();
            $table->foreignId('signed_mou_uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('signed_mou_uploaded_at')->nullable();
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_max_portal_users_check CHECK (max_portal_users BETWEEN 2 AND 10)');
        DB::statement('ALTER TABLE employers ADD CONSTRAINT employers_signed_mou_check CHECK (
            (signed_mou_path IS NULL AND signed_mou_mime_type IS NULL AND signed_mou_size_bytes IS NULL AND signed_mou_sha256 IS NULL AND signed_mou_uploaded_by IS NULL AND signed_mou_uploaded_at IS NULL)
            OR (signed_mou_path IS NOT NULL AND signed_mou_mime_type IS NOT NULL AND signed_mou_size_bytes IS NOT NULL AND signed_mou_sha256 IS NOT NULL AND signed_mou_uploaded_by IS NOT NULL AND signed_mou_uploaded_at IS NOT NULL)
        )');
    }

    public function down(): void
    {
        // Fixed SQL with no input, so no bindings are needed.
        DB::statement('ALTER TABLE employers DROP CONSTRAINT IF EXISTS employers_signed_mou_check');
        DB::statement('ALTER TABLE employers DROP CONSTRAINT IF EXISTS employers_max_portal_users_check');

        Schema::table('employers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_mou_uploaded_by');
            $table->dropColumn(['max_portal_users', 'signed_mou_path', 'signed_mou_mime_type', 'signed_mou_size_bytes', 'signed_mou_sha256', 'signed_mou_uploaded_at']);
        });
    }
};

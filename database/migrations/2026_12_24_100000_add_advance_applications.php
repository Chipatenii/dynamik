<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Applying for an advance (PHASES.md P2-02, P2-04 and P2-18, SYSTEM_DESIGN.md sections 4 and
 * 6.8): the uploaded payslip and pre-approval form, the employer's pre-approval form setting,
 * and the key that stops one form creating two advances. Advances made before this have no
 * files and no key, so those columns stay empty for them.
 */
return new class extends Migration
{
    private const DOCUMENTS = ['payslip', 'pre_approval_form'];

    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            $table->boolean('pre_approval_form_required')->default(false);
        });

        Schema::table('advances', function (Blueprint $table) {
            $table->uuid('application_key')->nullable();
            $table->unique(['borrower_id', 'application_key']);
        });

        Schema::table('affordability_assessments', function (Blueprint $table) {
            foreach (self::DOCUMENTS as $document) {
                $table->string("{$document}_path")->nullable();
                $table->string("{$document}_mime_type", 64)->nullable();
                $table->unsignedInteger("{$document}_size_bytes")->nullable();
                $table->char("{$document}_sha256", 64)->nullable();
            }
        });

        // A file is recorded whole or not at all. Fixed SQL with no input, so no bindings are needed.
        foreach (self::DOCUMENTS as $document) {
            DB::statement("ALTER TABLE affordability_assessments ADD CONSTRAINT affordability_{$document}_check CHECK (num_nonnulls({$document}_path, {$document}_mime_type, {$document}_size_bytes, {$document}_sha256) IN (0, 4))");
        }
    }

    public function down(): void
    {
        Schema::table('affordability_assessments', function (Blueprint $table) {
            foreach (self::DOCUMENTS as $document) {
                // PostgreSQL drops a check with the columns it reads.
                $table->dropColumn(["{$document}_path", "{$document}_mime_type", "{$document}_size_bytes", "{$document}_sha256"]);
            }
        });

        Schema::table('advances', function (Blueprint $table) {
            $table->dropUnique(['borrower_id', 'application_key']);
            $table->dropColumn('application_key');
        });

        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn('pre_approval_form_required');
        });
    }
};

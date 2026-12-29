<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The documents each employer asks for with every application (PHASES.md P2-19,
 * SYSTEM_DESIGN.md section 6.8): two more ticks on employers, and one row for each uploaded
 * file. A file has no advance until its application is submitted.
 *
 * The payslips and forms recorded on affordability_assessments are copied here. Those columns
 * stay, no longer used, so the previous release still runs if this one is rolled back. A later
 * migration drops them.
 */
return new class extends Migration
{
    private const COPIED = ['payslip', 'pre_approval_form'];

    public function up(): void
    {
        Schema::table('employers', function (Blueprint $table) {
            // Ticked for every employer, as every application already needed a payslip.
            $table->boolean('payslips_required')->default(true);
            $table->boolean('bank_statements_required')->default(false);
        });

        Schema::create('advance_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained()->restrictOnDelete();
            $table->foreignId('advance_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->string('path')->unique();
            $table->string('mime_type', 64);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamps();

            $table->index(['advance_id', 'type']);
        });

        // Fixed SQL with no input, so no bindings are needed.
        DB::statement("ALTER TABLE advance_documents ADD CONSTRAINT advance_documents_type_check CHECK (type IN ('payslip', 'bank_statement', 'pre_approval_form'))");
        // The same file is never kept twice for one application.
        DB::statement('CREATE UNIQUE INDEX advance_documents_waiting_unique ON advance_documents (borrower_id, sha256) WHERE advance_id IS NULL');

        foreach (self::COPIED as $type) {
            DB::statement("INSERT INTO advance_documents (borrower_id, advance_id, type, path, mime_type, size_bytes, sha256, created_at, updated_at)
                SELECT advances.borrower_id, advances.id, '{$type}', assessments.{$type}_path, assessments.{$type}_mime_type, assessments.{$type}_size_bytes, assessments.{$type}_sha256, assessments.created_at, assessments.created_at
                FROM affordability_assessments AS assessments
                JOIN advances ON advances.id = assessments.advance_id
                WHERE assessments.{$type}_path IS NOT NULL
                ORDER BY assessments.id");
        }
    }

    public function down(): void
    {
        // The first file of each type goes back to where the previous release reads it. A second
        // payslip and bank statements have no place there, so only their files are left on disk.
        foreach (self::COPIED as $type) {
            DB::statement("UPDATE affordability_assessments AS assessments
                SET {$type}_path = first.path, {$type}_mime_type = first.mime_type, {$type}_size_bytes = first.size_bytes, {$type}_sha256 = first.sha256
                FROM (SELECT DISTINCT ON (advance_id) * FROM advance_documents WHERE type = '{$type}' AND advance_id IS NOT NULL ORDER BY advance_id, id) AS first
                WHERE first.advance_id = assessments.advance_id AND assessments.{$type}_path IS NULL");
        }

        Schema::dropIfExists('advance_documents');

        Schema::table('employers', function (Blueprint $table) {
            $table->dropColumn(['payslips_required', 'bank_statements_required']);
        });
    }
};

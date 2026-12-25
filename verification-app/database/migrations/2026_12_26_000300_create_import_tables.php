<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spreadsheet imports (the Google Sheets migration). An import keeps its
 * file's hash, the column mapping and the counts for good; the file and each
 * row's raw values are deleted 30 days after it finishes. Nothing in a row's
 * errors names a patient.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('uploaded_by')->constrained('users')->restrictOnDelete();
            // Who started the import: recorded as the creator of each imported verification.
            $table->foreignUlid('started_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('original_filename', 190);
            // Encrypted file on the imports disk; null once deleted.
            $table->string('storage_path', 190)->nullable();
            $table->char('file_sha256', 64);
            // The workbook's sheet names, and the one chosen.
            $table->json('sheets')->nullable();
            $table->string('sheet_name', 120)->nullable();
            $table->string('form_type', 10);
            $table->string('status', 20);
            // Why a check failed, e.g. an unreadable file. Never patient data.
            $table->string('problem', 255)->nullable();
            // Column headers (as in the file) and which field each one fills. No patient data.
            $table->json('headers')->nullable();
            $table->json('column_mapping')->nullable();
            // Unknown employee and insurance company names found by the check, with counts.
            $table->json('findings')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('raw_purged_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'id'], 'imports_client_id_unique');
            $table->index('file_sha256', 'imports_file_sha256');
            $table->index(['client_id', 'created_at'], 'imports_client_created');
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->ulid('import_id');
            $table->ulid('client_id');
            // The row's number in the spreadsheet, as people see it (the header is row 1).
            $table->unsignedInteger('row_number');
            $table->string('status', 20);
            // Encrypted JSON of the row's cells; null once the raw data is deleted.
            $table->mediumText('raw_data_enc')->nullable();
            // [{ field, message }], without the cell's value.
            $table->json('errors')->nullable();
            // A keyed hash of the patient's name, date of birth and ID: rows with the
            // same key are the same person and share one duplicate decision.
            $table->char('patient_key', 64)->nullable();
            $table->json('candidate_patient_ids')->nullable();
            $table->string('resolution', 20)->nullable();
            $table->ulid('resolved_patient_id')->nullable();
            $table->ulid('verification_id')->nullable();
            $table->timestamps();

            $table->unique(['import_id', 'row_number'], 'ir_import_row');
            $table->index(['import_id', 'status'], 'ir_import_status');
            $table->index(['import_id', 'patient_key'], 'ir_import_patient_key');
            $table->foreign(['client_id', 'import_id'], 'ir_same_client')
                ->references(['client_id', 'id'])->on('imports')->restrictOnDelete();
            $table->foreign(['client_id', 'verification_id'], 'ir_verification_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
            $table->foreign(['client_id', 'resolved_patient_id'], 'ir_patient_same_client')
                ->references(['client_id', 'id'])->on('patients')->restrictOnDelete();
        });

        // Phase 2 left verification_records.import_id without a key until this table existed.
        Schema::table('verification_records', function (Blueprint $table) {
            $table->index(['client_id', 'import_id'], 'vr_client_import');
            $table->foreign(['client_id', 'import_id'], 'vr_import_same_client')
                ->references(['client_id', 'id'])->on('imports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('verification_records', function (Blueprint $table) {
            $table->dropForeign('vr_import_same_client');
            $table->dropIndex('vr_client_import');
        });
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('imports');
    }
};

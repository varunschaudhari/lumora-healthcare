<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Generated verification PDFs. Each version is an immutable file plus the
 * exact data it was made from, so any PDF that went out can be explained
 * later. A new version is made only when that data has changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->unsignedInteger('version_no');
            // The record's lock_version when the PDF was made, for reference.
            $table->unsignedInteger('record_lock_version');
            $table->string('form_type', 10);
            $table->string('storage_path', 190);
            $table->char('sha256', 64);
            $table->unsignedInteger('size_bytes');
            // Encrypted: the data printed on the PDF, including patient details.
            $table->mediumText('data_snapshot_enc');
            $table->string('reason', 20);
            $table->foreignUlid('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('generated_at');

            $table->unique(['verification_id', 'version_no'], 'pv_verification_version');
            $table->index(['client_id', 'generated_at'], 'pv_client_generated');
            $table->foreign(['client_id', 'verification_id'], 'pv_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE pdf_versions ADD CONSTRAINT pv_version_positive CHECK (version_no > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_versions');
    }
};

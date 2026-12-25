<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The parts of a verification beyond the short form, plus its status
     * history and attached files. Every row carries client_id, and its
     * foreign key to the verification includes client_id.
     */
    public function up(): void
    {
        // Full form only. Text fields are entered exactly as the payer stated them.
        Schema::create('verification_full_details', function (Blueprint $table) {
            $table->ulid('verification_id')->primary();
            $table->ulid('client_id');
            $table->decimal('family_deductible', 10, 2)->nullable();
            $table->decimal('remaining_family_deductible', 10, 2)->nullable();
            $table->string('missing_tooth_clause', 20)->nullable();
            $table->text('missing_tooth_notes')->nullable();
            $table->text('replacement_limitations')->nullable();
            $table->text('downgrade_provisions')->nullable();
            $table->text('alternate_benefits')->nullable();
            $table->text('age_limitations')->nullable();
            $table->text('exclusions')->nullable();
            $table->text('coordination_of_benefits')->nullable();
            $table->text('out_of_network_benefits')->nullable();
            $table->text('claim_submission_address')->nullable();
            $table->text('payer_contact_details')->nullable();
            $table->timestamps();

            $table->foreign(['client_id', 'verification_id'], 'vfd_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE verification_full_details ADD CONSTRAINT vfd_amounts_not_negative CHECK ('
            .'(family_deductible IS NULL OR family_deductible >= 0)'
            .' AND (remaining_family_deductible IS NULL OR remaining_family_deductible >= 0))');

        // Full form: one row per coverage category.
        Schema::create('verification_benefits', function (Blueprint $table) {
            $table->id();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->string('category', 20);
            $table->decimal('coverage_percent', 5, 2)->nullable();
            // For answers such as "Not covered".
            $table->string('coverage_text', 100)->nullable();
            $table->string('waiting_period', 100)->nullable();
            $table->string('frequency_limits', 255)->nullable();
            $table->string('remaining_benefits', 100)->nullable();
            $table->text('restrictions')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['verification_id', 'category'], 'vb_verification_category');
            $table->foreign(['client_id', 'verification_id'], 'vb_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE verification_benefits ADD CONSTRAINT vb_percent_range CHECK ('
            .'coverage_percent IS NULL OR (coverage_percent >= 0 AND coverage_percent <= 100))');

        // Full form: frequency limits, the standard procedures plus any "other" rows.
        Schema::create('verification_frequency_limits', function (Blueprint $table) {
            $table->id();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->string('procedure_key', 30);
            // Only for "other".
            $table->string('procedure_label', 100)->nullable();
            $table->string('limit_text', 190)->nullable();
            $table->date('last_service_date')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['verification_id', 'sort_order'], 'vfl_verification_order');
            $table->foreign(['client_id', 'verification_id'], 'vfl_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        // Full form: extra fields a payer or practice needs.
        Schema::create('verification_custom_fields', function (Blueprint $table) {
            $table->id();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->string('label', 100);
            $table->text('value')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['verification_id', 'sort_order'], 'vcf_verification_order');
            $table->foreign(['client_id', 'verification_id'], 'vcf_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        // Written in the same transaction as every status change. Never updated.
        Schema::create('verification_status_history', function (Blueprint $table) {
            $table->id();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12);
            $table->string('failure_reason', 30)->nullable();
            $table->text('comment')->nullable();
            $table->foreignUlid('changed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('changed_at');

            $table->index(['verification_id', 'changed_at'], 'vsh_verification_changed');
            $table->index(['client_id', 'to_status', 'changed_at'], 'vsh_client_status_changed');
            $table->index(['changed_by', 'changed_at'], 'vsh_changed_by');
            $table->foreign(['client_id', 'verification_id'], 'vsh_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        // Files attached to a verification, such as a payer-portal screenshot.
        // The file is stored encrypted under a random name. Removing an
        // attachment deletes the file but keeps this row as a record.
        Schema::create('verification_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('verification_id');
            $table->ulid('client_id');
            $table->string('original_name', 190);
            $table->string('storage_path', 190)->nullable();
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->foreignUlid('uploaded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignUlid('removed_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->index(['verification_id', 'created_at'], 'vd_verification_created');
            $table->foreign(['client_id', 'verification_id'], 'vd_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        // A reason given for a change, such as the required reason for editing
        // a completed verification. Encrypted: it may mention patient details.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->text('reason')->nullable()->after('changes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
        Schema::dropIfExists('verification_documents');
        Schema::dropIfExists('verification_status_history');
        Schema::dropIfExists('verification_custom_fields');
        Schema::dropIfExists('verification_frequency_limits');
        Schema::dropIfExists('verification_benefits');
        Schema::dropIfExists('verification_full_details');
    }
};

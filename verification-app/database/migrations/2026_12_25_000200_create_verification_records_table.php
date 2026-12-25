<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per verification. A new verification for the same patient is a
     * new row, never an update of an earlier one.
     *
     * `status` is how the verification went; `eligibility_status` is what the
     * payer said about coverage. Money is nullable: blank means "not stated
     * by the payer", never zero. Nothing is calculated.
     */
    public function up(): void
    {
        Schema::create('verification_number_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('verification_records', function (Blueprint $table) {
            // Identity
            $table->ulid('id')->primary();
            $table->string('record_number', 20)->unique();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->string('form_type', 10);
            // Set when this record was started with "Re-verify" from an earlier one.
            $table->ulid('previous_verification_id')->nullable();

            // Patient
            $table->ulid('patient_id');
            $table->ulid('subscriber_id')->nullable();
            $table->string('relationship_to_subscriber', 10)->nullable();
            $table->date('date_of_service')->nullable();

            // Insurance
            $table->foreignUlid('insurance_company_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('plan_name', 150)->nullable();
            $table->text('member_id_enc')->nullable();
            $table->char('member_id_bidx', 64)->nullable();
            $table->string('group_name', 150)->nullable();
            $table->string('group_number', 50)->nullable();
            $table->string('payer_id', 30)->nullable();

            // Eligibility, as stated by the payer
            $table->date('verification_date')->nullable();
            $table->string('eligibility_status', 20)->nullable();
            $table->date('effective_date')->nullable();
            $table->date('termination_date')->nullable();
            $table->decimal('individual_deductible', 10, 2)->nullable();
            $table->decimal('remaining_individual_deductible', 10, 2)->nullable();
            $table->decimal('annual_maximum', 10, 2)->nullable();
            $table->decimal('remaining_annual_maximum', 10, 2)->nullable();

            // Outcome
            $table->string('status', 12)->default('draft');
            $table->string('failure_reason', 30)->nullable();
            $table->text('failure_comment')->nullable();
            $table->timestamp('completed_at')->nullable();

            // Call notes
            $table->string('reference_number', 80)->nullable();
            $table->string('rep_name', 120)->nullable();
            $table->string('call_reference_number', 80)->nullable();
            $table->text('remarks')->nullable();

            // People
            $table->foreignUlid('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUlid('updated_by')->nullable()->constrained('users')->restrictOnDelete();

            // Housekeeping
            $table->unsignedInteger('lock_version')->default(1);
            $table->string('source', 10)->default('manual');
            // The imports table arrives in Phase 6; its foreign key is added then.
            $table->ulid('import_id')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'id'], 'vr_client_id_unique');
            $table->index(['client_id', 'verification_date'], 'vr_client_date');
            $table->index(['client_id', 'status', 'verification_date'], 'vr_client_status_date');
            $table->index(['client_id', 'patient_id', 'verification_date'], 'vr_client_patient_date');
            $table->index(['verified_by', 'verification_date'], 'vr_verified_by_date');
            $table->index(['insurance_company_id', 'verification_date'], 'vr_payer_date');
            $table->index(['client_id', 'member_id_bidx'], 'vr_client_member_id');
            $table->index(['client_id', 'group_number'], 'vr_client_group_number');
            $table->index(['client_id', 'date_of_service'], 'vr_client_service_date');
            $table->index(['client_id', 'created_at'], 'vr_client_created');

            // Including client_id means a verification can't point at another practice's patient,
            // subscriber or earlier verification, even through a bug or a bad import.
            $table->foreign(['client_id', 'patient_id'], 'vr_patient_same_client')
                ->references(['client_id', 'id'])->on('patients')->restrictOnDelete();
            $table->foreign(['client_id', 'subscriber_id'], 'vr_subscriber_same_client')
                ->references(['client_id', 'id'])->on('subscribers')->restrictOnDelete();
            $table->foreign(['client_id', 'previous_verification_id'], 'vr_previous_same_client')
                ->references(['client_id', 'id'])->on('verification_records')->restrictOnDelete();
        });

        $checks = [
            // A failure reason exactly when the verification failed.
            'vr_failure_reason' => "(status = 'failed' AND failure_reason IS NOT NULL) OR (status <> 'failed' AND failure_reason IS NULL)",
            // A completed verification records what the payer said about eligibility.
            'vr_completed_eligibility' => "status <> 'completed' OR (eligibility_status IS NOT NULL AND completed_at IS NOT NULL)",
            'vr_termination_after_effective' => 'termination_date IS NULL OR effective_date IS NULL OR termination_date >= effective_date',
            'vr_amounts_not_negative' => '(individual_deductible IS NULL OR individual_deductible >= 0)'
                .' AND (remaining_individual_deductible IS NULL OR remaining_individual_deductible >= 0)'
                .' AND (annual_maximum IS NULL OR annual_maximum >= 0)'
                .' AND (remaining_annual_maximum IS NULL OR remaining_annual_maximum >= 0)',
            'vr_lock_version_positive' => 'lock_version >= 1',
        ];

        foreach ($checks as $name => $condition) {
            DB::statement("ALTER TABLE verification_records ADD CONSTRAINT {$name} CHECK ({$condition})");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('verification_records');
        Schema::dropIfExists('verification_number_sequences');
    }
};

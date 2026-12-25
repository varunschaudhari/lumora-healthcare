<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Patients and subscribers (policy holders), both owned by one practice.
     *
     * Dates of birth are encrypted (dob_enc) with a keyed hash (dob_bidx) for
     * exact search. Names stay plain text so staff can search by prefix.
     * Patients are never merged automatically.
     */
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            // The practice's own patient or chart number.
            $table->string('practice_patient_id', 50)->nullable();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->text('dob_enc')->nullable();
            $table->char('dob_bidx', 64)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Child tables reference (client_id, id) so they can't point at another practice's patient.
            $table->unique(['client_id', 'id']);
            $table->unique(['client_id', 'practice_patient_id']);
            $table->index(['client_id', 'last_name', 'first_name']);
            $table->index(['client_id', 'dob_bidx']);
        });

        Schema::create('subscribers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->text('dob_enc')->nullable();
            $table->char('dob_bidx', 64)->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['client_id', 'id']);
            $table->index(['client_id', 'last_name', 'first_name']);
            $table->index(['client_id', 'dob_bidx']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscribers');
        Schema::dropIfExists('patients');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Insurance companies (payers), shared by all practices. No patient data.
     * Aliases map other spellings ("Delta Dental of ST") to one payer, so
     * reports and spreadsheet imports group the same company together.
     */
    public function up(): void
    {
        Schema::create('insurance_companies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 150);
            // Lower case, punctuation and extra spaces removed: used for duplicate checks.
            $table->string('normalized_name', 150)->unique();
            $table->string('default_payer_id', 20)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website', 190)->nullable();
            $table->text('claims_address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name']);
        });

        Schema::create('insurance_company_aliases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('insurance_company_id')->constrained()->cascadeOnDelete();
            $table->string('alias', 150);
            $table->string('normalized_alias', 150)->unique();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('insurance_company_aliases');
        Schema::dropIfExists('insurance_companies');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dental practices (clients) and which employees may see each one.
     * Practices are deactivated, never deleted.
     */
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 150);
            // Short prefix such as "NS", unique, upper case.
            $table->string('code', 10)->unique();
            $table->string('legal_name', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('address_line1', 190)->nullable();
            $table->string('address_line2', 190)->nullable();
            $table->string('city', 100)->nullable();
            $table->char('state', 2)->nullable();
            $table->string('zip', 10)->nullable();
            $table->string('timezone', 64)->default('America/Chicago');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name']);
        });

        Schema::create('client_user', function (Blueprint $table) {
            $table->foreignUlid('client_id')->constrained()->restrictOnDelete();
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            // May change a verification after it has been marked Completed.
            $table->boolean('can_edit_completed')->default(false);
            $table->ulid('assigned_by')->nullable();
            $table->timestamp('assigned_at')->nullable();

            $table->primary(['client_id', 'user_id']);
            $table->index('user_id');
            $table->foreign('assigned_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('client_user');
        Schema::dropIfExists('clients');
    }
};

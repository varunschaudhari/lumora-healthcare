<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * App-wide settings and the append-only audit log.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->json('value')->nullable();
            $table->ulid('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        // The app only ever inserts into this table: it never updates or deletes rows.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at')->useCurrent();
            $table->ulid('user_id')->nullable();
            $table->ulid('client_id')->nullable();
            // e.g. auth.login, user.invited, client.updated
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_id', 26)->nullable();
            // Encrypted JSON of changed fields: { field: { old, new } }.
            $table->text('changes')->nullable();
            // JSON without patient information, e.g. the email tried at a failed sign-in.
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('client_id')->references('id')->on('clients')->nullOnDelete();
            $table->index(['client_id', 'occurred_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['user_id', 'occurred_at']);
            $table->index(['action', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
    }
};

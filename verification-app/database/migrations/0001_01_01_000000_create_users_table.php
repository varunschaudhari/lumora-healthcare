<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Roles, users, sessions and the sign-in token tables.
     *
     * Users have ULID keys so their URLs can't be guessed. There is no self
     * sign-up: an admin invites each person (see user_invitation_tokens).
     */
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('key', 30)->unique();
            $table->string('name', 60);
        });

        // Reference data the app needs in every environment, matching App\Enums\Role.
        DB::table('roles')->insert([
            ['id' => 1, 'key' => 'admin', 'name' => 'Admin'],
            ['id' => 2, 'key' => 'employee', 'name' => 'Employee'],
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            // Set when the person accepts their invitation and chooses a password.
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->unsignedTinyInteger('role_id');
            $table->boolean('is_active')->default(true);
            $table->timestamp('password_changed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->ulid('invited_by')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->ulid('deactivated_by')->nullable();
            // Kept so Laravel's guard never fails, but "remember me" is switched off (see DisableRememberMe).
            $table->rememberToken();
            $table->timestamps();

            $table->foreign('role_id')->references('id')->on('roles');
            $table->foreign('invited_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('deactivated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // Separate from password resets so an invitation link (48 hours) and a
        // reset link (30 minutes) can never be used in place of each other.
        Schema::create('user_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignUlid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('user_invitation_tokens');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('roles');
    }
};

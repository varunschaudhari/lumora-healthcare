<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Fake staff accounts for tests and demos. By default: an active employee
 * who has accepted their invitation and set up MFA, like every real user.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * A fixed authenticator secret, so tests can produce valid codes.
     */
    public const TOTP_SECRET = 'JBSWY3DPEHPK3PXP';

    /**
     * @var array<int, string>
     */
    public const RECOVERY_CODES = ['demo-recovery-1', 'demo-recovery-2', 'demo-recovery-3'];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role_id' => Role::Employee,
            'is_active' => true,
            'remember_token' => Str::random(10),
            'two_factor_secret' => encrypt(self::TOTP_SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(self::RECOVERY_CODES)),
            'two_factor_confirmed_at' => now(),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['role_id' => Role::Admin]);
    }

    /**
     * Signed up but no authenticator app yet: every page sends them to MFA setup.
     */
    public function withoutTwoFactor(): static
    {
        return $this->state(fn () => [
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Invited, but hasn't chosen a password yet.
     */
    public function invited(): static
    {
        return $this->withoutTwoFactor()->state(fn () => ['email_verified_at' => null]);
    }

    public function deactivated(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
            'deactivated_at' => now(),
        ]);
    }
}

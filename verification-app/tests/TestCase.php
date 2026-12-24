<?php

namespace Tests;

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use PragmaRX\Google2FA\Google2FA;

abstract class TestCase extends BaseTestCase
{
    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    /**
     * The current 6-digit code for the factory's fixed authenticator secret.
     */
    protected function totpCode(string $secret = UserFactory::TOTP_SECRET): string
    {
        return (new Google2FA)->getCurrentOtp($secret);
    }

    /**
     * Marks the password as just re-entered, as after the confirm-password screen.
     *
     * @return $this
     */
    protected function withConfirmedPassword(): static
    {
        return $this->withSession(['auth.password_confirmed_at' => time()]);
    }
}

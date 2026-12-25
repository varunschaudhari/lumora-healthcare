<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Two-factor sign-in is mandatory: no page loads until it's set up, and it
 * can't be switched off.
 */
class MandatoryTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_without_mfa_every_app_page_sends_you_to_setup(): void
    {
        $user = User::factory()->admin()->withoutTwoFactor()->create();

        foreach ([route('dashboard'), route('employees.index'), route('settings.practices.index'), route('account.profile.edit')] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect(route('two-factor.setup'));
        }
    }

    public function test_when_mfa_is_optional_the_app_opens_without_it(): void
    {
        config(['lumora.mfa_required' => false]);
        $user = User::factory()->admin()->withoutTwoFactor()->create();

        foreach ([route('dashboard'), route('employees.index'), route('settings.practices.index'), route('account.profile.edit')] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }

        $this->actingAs($user)->withConfirmedPassword()->get(route('account.security.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('mfaRequired', false)->where('twoFactorEnabled', false));
        $this->actingAs($user)->get(route('settings.security'))
            ->assertInertia(fn (Assert $page) => $page->where('policy.mfaRequired', false));
    }

    public function test_mfa_is_required_unless_switched_off(): void
    {
        $this->assertTrue(config('lumora.mfa_required'));

        $user = User::factory()->admin()->create();
        $this->actingAs($user)->get(route('settings.security'))
            ->assertInertia(fn (Assert $page) => $page->where('policy.mfaRequired', true));
    }

    public function test_the_setup_page_opens_without_mfa(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->actingAs($user)->get(route('two-factor.setup'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/two-factor-setup')
                ->where('confirmed', false));
    }

    public function test_people_with_mfa_skip_the_setup_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('two-factor.setup'))->assertRedirect(route('dashboard'));
    }

    public function test_setting_up_an_authenticator_unlocks_the_app_and_is_audited(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();

        $this->actingAs($user)->withConfirmedPassword()
            ->post(route('two-factor.enable'))
            ->assertSessionHasNoErrors();

        $secret = decrypt($user->fresh()->two_factor_secret);
        $code = (new Google2FA)->getCurrentOtp($secret);

        $this->actingAs($user)->withConfirmedPassword()
            ->post(route('two-factor.confirm'), ['code' => $code])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->hasConfirmedTwoFactor());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_enabled', 'user_id' => $user->id]);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_confirmed_mfa_cannot_be_switched_off(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withConfirmedPassword()
            ->delete(route('two-factor.disable'))
            ->assertForbidden();

        $this->assertTrue($user->fresh()->hasConfirmedTwoFactor());
    }

    public function test_a_setup_that_was_never_confirmed_can_be_cancelled(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $this->actingAs($user)->withConfirmedPassword()->post(route('two-factor.enable'));
        $this->assertNotNull($user->fresh()->two_factor_secret);

        $this->actingAs($user)->withConfirmedPassword()->delete(route('two-factor.disable'))->assertRedirect();

        $this->assertNull($user->fresh()->two_factor_secret);
    }
}

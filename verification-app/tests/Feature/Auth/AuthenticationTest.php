<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Signing in: password, then authenticator code. No sign-up, no "remember me",
 * a generic error for every refusal, and a lockout after 5 failures.
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sign_in_screen_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/login'));
    }

    public function test_there_is_no_self_sign_up(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'x', 'email' => 'x@example.com'])->assertNotFound();
    }

    public function test_correct_password_leads_to_the_authenticator_code_step(): void
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_a_valid_authenticator_code_completes_sign_in_and_is_audited(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => $this->totpCode()])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login')->where('user_id', $user->id)->count());
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_a_wrong_authenticator_code_is_refused(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.mfa_failed', 'user_id' => $user->id]);
    }

    public function test_a_recovery_code_works_only_once(): void
    {
        $user = User::factory()->create();
        $code = UserFactory::RECOVERY_CODES[0];

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.recovery_code_used', 'user_id' => $user->id]);

        $this->post(route('logout'));
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['recovery_code' => $code])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_a_wrong_password_is_refused_with_a_generic_message_and_audited(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
        $log = AuditLog::query()->where('action', 'auth.login_failed')->sole();
        $this->assertSame($user->email, $log->meta['email']);
    }

    public function test_deactivated_accounts_cannot_sign_in(): void
    {
        $user = User::factory()->deactivated()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_invited_people_cannot_sign_in_before_choosing_a_password(): void
    {
        $user = User::factory()->invited()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_five_failed_attempts_lock_the_account_out_for_15_minutes(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $_) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        }

        // Even the right password is refused while locked out.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, session('errors')->getBag('default')->count());
        $this->assertStringContainsString('Too many', session('errors')->first('email'));
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.lockout']);

        // After 15 minutes the lockout ends.
        $this->travel(16)->minutes();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
    }

    public function test_four_failed_attempts_do_not_lock_the_account(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 4) as $_) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
        }

        // Each failure counts once: the 5th attempt, with the right password, still works.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertSame(4, AuditLog::query()->where('action', 'auth.login_failed')->count());
    }

    public function test_remember_me_is_ignored(): void
    {
        $user = User::factory()->withoutTwoFactor()->create();
        $tokenBefore = $user->getRememberToken();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $this->assertAuthenticatedAs($user);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringStartsNotWith('remember_web_', $cookie->getName());
        }
        // Laravel would have stored a new remember token if "remember me" had worked.
        $this->assertSame($tokenBefore, $user->fresh()->getRememberToken());
    }

    public function test_signing_out_is_audited(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'user_id' => $user->id]);
    }

    public function test_an_idle_sign_out_is_recorded_as_an_idle_timeout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'), ['reason' => 'idle']);

        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.idle_timeout', 'user_id' => $user->id]);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\AbsoluteSessionTimeout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sessions: 15 minutes idle, 12 hours at most, encrypted; deactivated
 * accounts are signed out at once; strict browser security headers.
 */
class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_sessions_expire_after_15_idle_minutes_and_are_encrypted(): void
    {
        $this->assertSame(15, config('session.lifetime'));
        $this->assertTrue((bool) config('session.encrypt'));
        $this->assertTrue((bool) config('session.http_only'));
    }

    public function test_a_session_ends_12_hours_after_sign_in(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession([AbsoluteSessionTimeout::SESSION_KEY => now()->subHours(12)->subMinute()->getTimestamp()])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.session_expired', 'subject_id' => $user->id]);
    }

    public function test_a_session_under_12_hours_continues(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession([AbsoluteSessionTimeout::SESSION_KEY => now()->subHours(11)->getTimestamp()])
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_a_deactivated_account_is_signed_out_on_its_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_stay_signed_in_answers(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('session.keep-alive'))->assertOk()->assertJson(['ok' => true]);
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get(route('login'));

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_signed_in_pages_are_never_cached(): void
    {
        $user = User::factory()->create();

        $cacheControl = (string) $this->actingAs($user)->get(route('dashboard'))->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cacheControl);
    }
}
